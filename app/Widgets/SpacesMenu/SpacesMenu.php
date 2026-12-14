<?php

namespace App\Widgets\SpacesMenu;

use App\Contact;
use App\Info;
use App\Subscription;
use App\Widgets\SpaceInfo\SpaceInfo;
use App\Widgets\SpaceRooms\SpaceRooms;
use Movim\Scheduler;
use Movim\Widget\Base;
use Movim\XMPPUri;
use Moxl\Stanza\Space;
use Moxl\Xec\Action\Disco\Request;
use Moxl\Xec\Action\Muc\SetAffiliations as MucSetAffiliations;
use Moxl\Xec\Action\Pubsub\GetAffiliations;
use Moxl\Xec\Action\Pubsub\Unsubscribe;
use Moxl\Xec\Action\PubsubSubscription\Add;
use Moxl\Xec\Action\PubsubSubscription\Remove;
use Moxl\Xec\Action\Space\Create;
use Moxl\Xec\Action\Space\GetRooms;
use Moxl\Xec\Action\Space\SetAffiliations;
use Moxl\Xec\Action\Space\SetSubscription;
use Moxl\Xec\Action\Space\Subscribe;
use Moxl\Xec\Payload\Packet;
use Respect\Validation\Validator;

class SpacesMenu extends Base
{
    public function load()
    {
        $this->registerEvent('space_create_handle', 'onSpaceCreated');
        $this->registerEvent('pubsubsubscription_add_handle', 'onPubsubSubscription');
        $this->registerEvent('pubsubsubscription_remove_handle', 'onPubsubSubscription');
        $this->registerEvent('pubsubsubscription_get_handle', 'onPubsubSubscription');
        $this->registerEvent('pubsub_getitem_avatar', 'onPubsubAvatar');
        $this->registerEvent('pubsub_getitem_space_banner', 'onPubsubAvatar');
        $this->registerEvent('space_getrooms_handle', 'onRooms');
        $this->registerEvent('space_subscribe_errorclosednode', 'onClosedNode');
        $this->registerEvent('space_subscribe_erroritemnotfound', 'onItemNotFound');
        $this->registerEvent('space_subscribe_errorpendingsubscription', 'onPendingSubscription');
        $this->registerEvent('space_setsubscription_handle', 'onSetSubscription');
        $this->registerEvent('message_pubsub_subscribed', 'onMessageSubscribed');
        $this->registerEvent('space_counter', 'onCounter');

        $this->addjs('spacesmenu.js');
        $this->addcss('spacesmenu.css');

        Scheduler::getInstance()->registerPeriodic(
            key: 'resync_spaces_affiliations',
            eachXSeconds: 3600,
            function: function () {
                $this->ajaxResyncAffiliations();
            }
        );
    }

    public function onCounter(Packet $packet)
    {
        $this->rpc('MovimUtils.setDataItem', '#' . $packet->from, 'counter', $packet->content);
    }

    public function onClosedNode(Packet $packet)
    {
        $this->toast(__('spacesmenu.locked_text'));
    }

    public function onPendingSubscription(Packet $packet)
    {
        $this->rpc('MovimTpl.replace', '#locked_try_again', $this->view('_spacesmenu_pending'));
    }

    public function onItemNotFound(Packet $packet)
    {
        $this->ajaxLeave($packet->content['server'], $packet->content['node']);
    }

    public function onSetSubscription(Packet $packet)
    {
        if ($packet->content['subscription'] == 'subscribed') {
            $this->toast($this->__('spacesmenu.contact_added'));
        } elseif ($packet->content['subscription'] == 'subscribed') {
            $this->toast($this->__('spacesmenu.contact_denied'));
        }
    }

    public function onPubsubAvatar(Packet $packet)
    {
        if ($info = Info::where('server', $packet->content['server'])
            ->where('node', $packet->content['node'])
            ->first()
        ) {
            if ($info->type == Space::NAMESPACE) {
                $this->ajaxHttpGet();
            }
        }
    }

    public function onMessageSubscribed(Packet $packet)
    {
        $this->onRooms($packet);
        $this->ajaxGetRooms($packet->content['server'], $packet->content['node']);
    }

    public function onRooms(Packet $packet)
    {
        $subscription = $this->me->subscriptions()
            ->spaces()
            ->where('server', $packet->content['server'])
            ->where('node', $packet->content['node'])
            ->first();

        if ($subscription) {
            $subscription->space_in = true;
            $subscription->save();
            $this->ajaxHttpGet();
        }
    }

    public function onPubsubSubscription(Packet $packet)
    {
        if ($packet->content['type'] == Subscription::SPACE_NODE) {
            foreach ($this->me->subscriptions()->spaces()->get() as $space) {
                if (! $space->info) {
                    $this->ajaxGetSpaceInfo($space->server, $space->node);
                }

                $this->ajaxGetOwnAffiliation($space->server, $space->node);
                $this->ajaxGetRooms($space->server, $space->node);
            }

            $this->ajaxHttpGet();
        }
    }

    /**
     * Force the resynchronization of the affiliations based on the Space node
     */
    public function ajaxResyncAffiliations()
    {
        if (!$this->me) {
            return;
        }

        $spaceOwnerSubscriptions = $this->me->subscriptions()
            ->spaces()
            ->whereRaw('(server, node) in (select server, node from affiliations where affiliation = ? and jid = ?)', ['owner', $this->me->id])
            ->get();

        foreach ($spaceOwnerSubscriptions as $subscription) {
            $r = $this->xmpp(new GetAffiliations);
            $r->setTo($subscription->server)
                ->setNode($subscription->node)
                ->query()
                ->then(function () use ($subscription) {
                    $spaceAffiliations = Affiliation::where('server', $subscription->server)
                        ->where('node', $subscription->node)
                        ->get()
                        ->pluck('affiliation', 'jid');
                    foreach (
                        $subscription->spaceRooms()
                            ->with('members')
                            ->get() as $room
                    ) {
                        $members = $room->members->pluck('affiliation', 'jid');

                        // Set the Space rooms affiliation if they are not part of the Space node affiliations
                        foreach (
                            $spaceAffiliations->filter(function ($affiliation, $jid) use ($members) {
                                return !$members->has($jid) || $members->get($jid) != $affiliation;
                            }) as $jid => $affiliation
                        ) {
                            $changeAffiliation = $this->xmpp(new SetAffiliations);
                            $changeAffiliation->setTo($room->conference)
                                ->setAffiliations([$jid => $affiliation])
                                ->request();
                        }

                        // And remove affiliations from members that are not part of the Space
                        foreach (
                            $members->filter(function ($affiliation, $jid) use ($spaceAffiliations) {
                                return !$spaceAffiliations->has($jid);
                            }) as $jid => $affiliation
                        ) {
                            // Only remove the members, we can have external admins and SFUs
                            if ($affiliation == 'member') {
                                $changeAffiliation = $this->xmpp(new SetAffiliations);
                                $changeAffiliation->setTo($room->conference)
                                    ->setAffiliations([$jid => 'none'])
                                    ->request();
                            }
                        }
                    }
                });
        }
    }

    public function ajaxGetOwnAffiliation(string $server, string $node)
    {
        $this->xmpp(new GetAffiliations)
            ->setTo($server)
            ->setNode($node)
            ->asJid($this->me->id)
            ->request();
    }

    public function ajaxGetRooms(string $server, string $node)
    {
        $this->xmpp(new GetRooms)
            ->setTo($server)
            ->setNode($node)
            ->request();
    }

    public function onSpaceCreated(Packet $packet)
    {
        $this->toast($this->__('spacesmenu.space_created'));
        $this->ajaxGetSpaceInfo($packet->content['server'], $packet->content['node']);

        $this->xmpp(new SetSubscription)
            ->setTo($packet->content['server'])
            ->setNode($packet->content['node'])
            ->setJid($this->me->id)
            ->setSubscription('subscribed')
            ->request();

        $this->ajaxJoin($packet->content['server'], $packet->content['node']);
    }

    public function ajaxManageInvitation(string $server, string $node, string $jid)
    {
        $this->dialog($this->view('_spacesmenu_manage_invitation', [
            'server' => $server,
            'node' => $node,
            'info' => Info::space()->where('server', $server)->where('node', $node)->first(),
            'contact' => Contact::firstOrNew(['id' => $jid]),
        ]));
    }

    public function ajaxAcceptInvitation(string $server, string $node, string $jid)
    {
        $this->xmpp(new SetSubscription)
            ->setTo($server)
            ->setNode($node)
            ->setJid($jid)
            ->setSubscription('subscribed')
            ->request();

        $subscription = $this->me->subscriptions()->space($server, $node)->first();

        if ($subscription) {
            $this->xmpp(new SetAffiliations)
                ->setTo($server)
                ->setNode($node)
                ->setData([$jid => 'member'])
                ->request();

            foreach ($subscription->spaceRooms as $conference) {
                $this->xmpp(new MucSetAffiliations)
                    ->setTo($conference->conference)
                    ->setAffiliations([$jid => 'member'])
                    ->request();
            }
        }
    }

    public function ajaxDenyInvitation(string $server, string $node, string $jid)
    {
        $this->xmpp(new SetSubscription)
            ->setTo($server)
            ->setNode($node)
            ->setJid($jid)
            ->setSubscription('none')
            ->request();
    }

    public function ajaxJoinFromUri(string $uri)
    {
        $uri = new XMPPUri($uri);
        if ($uri->getType() == 'community') {
            $this->ajaxAddSubscription($uri->getServer(), $uri->getNode());
            $this->ajaxJoin($uri->getServer(), $uri->getNode());
        }
    }

    public function ajaxJoin(string $server, string $node)
    {
        $this->xmpp(new Subscribe)
            ->setTo($server)
            ->setNode($node)
            ->setFrom($this->me->id)
            ->query()
            ->then(function () use ($server, $node) {
                $this->toast($this->__('spacesmenu.subscribed'));
                $this->ajaxAddSubscription($server, $node);
            });
    }

    public function ajaxLeave(string $server, string $node)
    {
        $subscription = $this->me->subscriptions()->space($server, $node)->first();

        if ($subscription) {
            $this->xmpp(new Unsubscribe)
                ->setTo($server)
                ->setNode($node)
                ->setFrom($this->me->id)
                ->setSubid($subscription->subid)
                ->request();

            $this->ajaxRemoveSubscription($server, $node);
            $this->rpc('MovimUtils.redirect', $this->route('chat'));
        }
    }

    public function ajaxAddSubscription(string $server, string $node)
    {
        $this->xmpp(new Add)
            ->setServer($server)
            ->setNode($node)
            ->setFrom($this->me->id)
            ->setPEPNode(Subscription::SPACE_NODE)
            ->request();
    }

    public function ajaxRemoveSubscription(string $server, string $node)
    {
        $this->xmpp(new Remove)
            ->setServer($server)
            ->setNode($node)
            ->setFrom($this->me->id)
            ->setPEPNode(Subscription::SPACE_NODE)
            ->request();
    }

    public function ajaxGetSpaceInfo(string $server, string $node)
    {
        $this->xmpp(new Request)
            ->setTo($server)
            ->setNode($node)
            ->query()
            ->then(function () use ($server, $node) {
                $info = Info::where('server', $server)
                    ->where('node', $node)
                    ->first();

                if ($info->isSpace()) {
                    $this->rpc('MovimTpl.fill', '#spacesmenu_discover_result', $this->view('_spacesmenu_discover_result', [
                        'icon' => $info->getPicture(placeholder: $info->name),
                        'space' => $info,
                    ]));

                    $this->rpc('MovimUtils.removeClass', '#spacesmenu_discover_add', 'disabled');
                    $this->rpc('SpacesMenu.discoverJoin', $info->getUriAttribute());
                    return;
                }

                $this->rpc('MovimTpl.fill', '#spacesmenu_discover_result', $this->view('_spacesmenu_discover_error'));
            }, function () {
                $this->rpc('MovimTpl.fill', '#spacesmenu_discover_result', $this->view('_spacesmenu_discover_error'));
            });
    }

    public function ajaxHttpGet(?string $server = null, ?string $node = null, ?string $conference = null, ?bool $isMobile = false)
    {
        $this->rpc('MovimTpl.fill', '#spacesmenu_widget', $this->prepareMenu($server, $node));
        $this->rpc('Notif_ajaxGet', false);

        if ($server && $node) {
            $this->rpc('MovimUtils.pushSoftState', $this->route('space', [$server, $node]));

            $subscription = $this->me->subscriptions()->space($server, $node)->first();

            if ($subscription) {
                /**
                 * Because affiliations are not updated in real-time for now on ejabberd
                 * refresh it manually each time we switch Space...
                 * see https://github.com/processone/ejabberd/issues/4546
                 */
                $this->rpc('SpacesMenu_ajaxGetOwnAffiliation', $server, $node);

                (new SpaceRooms(user: $this->me, sessionId: $this->sessionId))->ajaxHttpGet($server, $node, setup: true);
                (new SpaceInfo(user: $this->me, sessionId: $this->sessionId))->ajaxHttpGet($server, $node, setup: true);

                if (! $isMobile) {
                    $this->rpc('SpaceRooms_ajaxHttpGetChat', $server, $node, $conference);
                }
            } else {
                $this->ajaxAdd($server, $node);
            }
        }
    }

    public function ajaxAdd(?string $server = null, ?string $node = null)
    {
        if ($server && $node && validateServerNode($server, $node)) {
            if (! validateServerNode($server, $node)) {
                return;
            }

            $info = Info::space()->where('server', $server)->where('node', $node)->first();

            $this->dialog($this->view('_spacesmenu_add', [
                'uri' => 'xmpp:' . $server . '?;node=' . $node,
                'info' => $info,
            ]));
        } else {
            $this->dialog($this->view('_spacesmenu_add'));
        }
    }

    public function ajaxCreate()
    {
        $this->dialog($this->view('_spacesmenu_create'));
    }

    public function ajaxCreateConfirm(\stdClass $form)
    {
        if (empty($form->title->value)) {
            $this->toast($this->__('spacesmenu.space_title_empty'));

            return;
        }

        $this->xmpp(new Create)
            ->setTo($this->me->session->getSpacesService()->server)
            ->setNode(generateKey(8))
            ->setTitle($form->title->value)
            ->request();

        $this->rpc('Dialog_ajaxClear');
    }

    public function ajaxLockedMenu(string $server, string $node)
    {
        $this->dialog($this->view('_spacesmenu_locked', [
            'server' => $server,
            'node' => $node,
        ]));
    }

    public function ajaxLeaveMenu(string $server, string $node)
    {
        $this->dialog($this->view('_spacesmenu_leave', [
            'server' => $server,
            'node' => $node,
        ]));
    }

    public function ajaxDiscoSpace(?string $key = null)
    {
        $this->rpc('MovimTpl.fill', '#spacemenu_discover_result', '');

        if (
            Validator::url()->isValid($key)
            && substr($key, 0, 4) == 'http'
        ) {
            $path = parse_url($key, PHP_URL_PATH);

            if ($path) {
                $parts = explode('/', $path);

                if (count($parts) && $parts[1] == 'space' && Validator::domain()->isValid($parts[2])) {
                    $this->ajaxGetSpaceInfo($parts[2], $parts[3]);
                    return;
                }
            }
        } else {
            $uri = new XMPPUri($key);

            if ($uri->getServer() && $uri->getNode()) {
                $this->ajaxGetSpaceInfo($uri->getServer(), $uri->getNode());
                return;
            }
        }

        if (! empty($key)) {
            $this->toast($this->__('spacesmenu.key_required'));
        }
    }

    public function prepareMenu(?string $server = null, ?string $node = null): string
    {
        $calls = $this->me->session->conferences()
            ->fromSpace()
            ->where('call', true)
            ->whereExists(fn ($query) => $query->selectRaw('1')
                ->from('presences')
                ->whereColumn('presences.jid', 'conferences.conference')
                ->whereColumn('presences.session_id', 'conferences.session_id')
                ->where(fn ($query) => $query->whereNotNull('presences.muji_xml')->orWhereNotNull('presences.coin_xml')))
            ->with(['mujiPresences', 'sfuPresence'])
            ->get()
            ->filter(fn ($conference) => $conference->hasActiveCall())
            ->map(fn ($conference) => $conference->space_server . '/' . $conference->space_node)
            ->flip();

        return $this->view('_spacesmenu', [
            'server' => $server,
            'node' => $node,
            'calls' => $calls,
            'spaces' => $this->me->subscriptions()->spaces()->orderBy('pinned', 'desc')->with('info')->get(),
        ]);
    }
}

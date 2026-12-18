<?php

namespace App\Widgets\SpaceRooms;

use App\Affiliation;
use App\Conference;
use App\Widgets\Rooms\Rooms;
use App\Widgets\SpacesMenu\SpacesMenu;
use Movim\Widget\Base;
use Moxl\Xec\Action\Muc\CreateGroupChat;
use Moxl\Xec\Action\Muc\Destroy;
use Moxl\Xec\Action\Muc\SetAffiliations;
use Moxl\Xec\Action\Muc\SetConfig;
use Moxl\Xec\Action\Muc\SetSubject;
use Moxl\Xec\Action\Presence\Muc;
use Moxl\Xec\Action\Space\DeleteRoom;
use Moxl\Xec\Action\Space\SetRoom;
use Moxl\Xec\Payload\Packet;

class SpaceRooms extends Base
{
    public function load()
    {
        $this->registerEvent('pubsub_getaffiliations_handle', 'onAffiliations');
        $this->registerEvent('presence_muc_errorregistrationrequired', 'onRoomRegistrationRequired');
        $this->registerEvent('space_addedroom', 'onEditedRooms');
        $this->registerEvent('space_deletedroom', 'onEditedRooms');
        $this->registerEvent('space_deleteroom_handle', 'onAffiliations');
        $this->registerEvent('space_directories', 'onDirectories');
        $this->registerEvent('space_getrooms_erroritemnotfound', 'onNotFound');
        $this->registerEvent('space_getrooms_handle', 'onRooms');
        $this->registerEvent('space_setdirectories_handle', 'onDirectories');
        $this->registerEvent('space_setroom_handle', 'onSetRoom');

        // We have a memory filter optimisation in onMujiOrSFUPresence
        $this->registerEvent('presence', 'onMujiOrSFUPresence');
        $this->registerEvent('presence_muji', 'onMujiOrSFUPresence', 'space*');
        $this->registerEvent('presence_sfu', 'onMujiOrSFUPresence', 'space*');

        $this->addcss('spacerooms.css');
        $this->addjs('spacerooms.js');
    }

    public function onSetRoom(Packet $packet)
    {
        $this->toast($this->__('spaceinfo.edited_room'));
        $this->onAffiliations(packet: $packet);
    }

    public function onAffiliations(Packet $packet)
    {
        [$server, $node] = array_values($packet->content);

        $this->ajaxHttpGet($server, $node);
    }

    public function onRoomRegistrationRequired(Packet $packet)
    {
        $this->rpc('MovimUtils.addClass', '#space' . cleanupId($packet->content), 'disabled');
    }

    public function onMujiOrSFUPresence(Packet $packet)
    {
        $sessionKey = 'muji_' . $packet->content->jid;
        $isMuji = linker($this->sessionId)->session->get($sessionKey);

        if ($isMuji === false) {
            return;
        }

        if (is_array($isMuji)) {
            $this->ajaxHttpGet($isMuji['server'], $isMuji['node']);

            return;
        }

        $conference = $this->me->session->conferences()
            ->fromSpace()
            ->where('conference', $packet->content->jid)
            ->first();

        if ($conference) {
            if ($conference->call) {
                /**
                 * We keep in memory the conference JID and filter on it to prevent DB queries each time we have a presence
                 */
                linker($this->sessionId)->session->set($sessionKey, [
                    'server' => $conference->space_server,
                    'node' => $conference->space_node,
                ]);

                $this->ajaxHttpGet($conference->space_server, $conference->space_node);
            } else {
                linker($this->sessionId)->session->set($sessionKey, false);
            }
        }
    }

    public function onDirectories(Packet $packet)
    {
        $this->toast($this->__('spaceinfo.edited_directories'));
        $this->ajaxHttpGet($packet->content['server'], $packet->content['node']);
    }

    public function onEditedRooms(Packet $packet)
    {
        $this->onRooms($packet);

        // Lets wait for the room to refresh
        global $loop;
        $loop->addTimer(2, function () use ($packet) {
            $this->ajaxHttpGet($packet->content['server'], $packet->content['node']);
        });
    }

    public function onRooms(Packet $packet)
    {
        $subscription = $this->me->subscriptions()
            ->spaces()
            ->where('server', $packet->content['server'])
            ->where('node', $packet->content['node'])
            ->first();

        if ($subscription) {
            $roomWidget = new Rooms(user: $this->me, sessionId: $this->sessionId);

            foreach ($subscription->spaceRooms as $room) {
                if ($room->autojoin && ! $room->connected) {
                    $roomWidget->ajaxJoin($room->conference, $room->nick);
                }
            }
        }
    }

    /**
     * The Space node is gone we remove it from the subscriptions
     */
    public function onNotFound(Packet $packet)
    {
        (new SpacesMenu(user: $this->me, sessionId: $this->sessionId))->ajaxRemoveSubscription(
            $packet->content['server'],
            $packet->content['node']
        );
    }

    public function ajaxHttpGetChat(string $server, string $node, ?string $id = null)
    {
        if ($id) {
            $this->rpc('Chat.getRoom', $id);

            return;
        }

        $subscription = $this->me->subscriptions()->space($server, $node)->first();

        if ($subscription && $firstRoom = $subscription->spaceRooms()->first()) {
            $this->rpc('Chat.getRoom', $firstRoom->conference);

            return;
        }

        $this->rpc('MovimTpl.fill', '#chat_widget', $this->view('_spacerooms_empty', [
            'subscription' => $subscription,
        ]));
    }

    public function ajaxHttpGet(string $server, string $node, ?bool $setup = false)
    {
        $subscription = $this->me->subscriptions()->space($server, $node)->first();

        if (! $subscription) {
            return;
        }

        $affiliation = Affiliation::where('server', $server)
            ->where('node', $node)
            ->where('jid', $this->me->id)
            ->first();

        if ($setup) {
            $this->rpc('MovimUtils.setClass', '#spacerooms', $this->getSpaceHTMLId($server, $node));
        }

        $this->rpc(
            'MovimTpl.fill',
            '#spacerooms.' . $this->getSpaceHTMLId($server, $node) . ' #spacerooms_widget',
            $this->view('_spacerooms', [
                'space_rooms' => $subscription->spaceRoomsHealed(),
                'edit' => ($affiliation && $affiliation->affiliation == 'owner'),
                'addplaceholder' => __('chatrooms.first_room_placeholder', '<i class="material-symbols">rule</i>'),
            ])
        );
        $this->rpc('SpaceRooms.init');

        // Reflect the call state on the Space icon, the presences are already loaded with the rooms
        $this->rpc(
            'MovimUtils.setDataItem',
            '#' . $subscription->counterId,
            'call',
            $subscription->spaceRooms->contains(fn ($conference) => $conference->hasActiveCall())
                ? 'active'
                : null
        );

        if ($affiliation && $affiliation->affiliation == 'owner') {
            $this->rpc('SpaceRooms.editable');
        }
    }

    public function ajaxAskAdd(string $server, string $node, ?string $directory = null)
    {
        $affiliation = Affiliation::where('server', $server)
            ->where('node', $node)
            ->where('jid', $this->me->id)
            ->first();

        if ($affiliation->affiliation == 'owner') {
            $this->dialog($this->view('_spacerooms_add', [
                'server' => $server,
                'node' => $node,
                'directory' => $directory
            ]));
        }
    }

    public function ajaxAdd(\stdClass $form)
    {
        if (empty($form->name->value)) {
            $this->toast($this->__('chatrooms.empty_name'));

            return;
        }

        $this->rpc('Dialog_ajaxClear');

        $id = generateUUID() . '@' . $this->me->session->getChatroomsServices()->first()->server;

        // Send the presence
        $this->xmpp(new Muc)
            ->noNotify()
            ->setTo($id)
            ->setNickname($this->me->username)
            ->request();

        $config = [
            'muc#roomconfig_pubsub' => 'xmpp:' . $form->server->value . '?;node=' . $form->node->value,
        ];

        if ($version = $this->me->session->version) {
            match ($version->name) {
                'ejabberd' => $config += ['mam' => 'true'],
                'Prosody' => $config += ['muc#roomconfig_enablearchiving' => 'true'],
                default => null,
            };
        }

        // Configure the MUC
        $this->xmpp(new CreateGroupChat)
            ->setTo($id)
            ->setName($form->name->value)
            ->setNick($this->me->username)
            ->setNotify(false)
            ->setExtraConfig($config)
            ->request();

        // Publish the item in the Space
        $conference = new Conference;
        $conference->space_server = $form->server->value;
        $conference->space_node = $form->node->value;
        $conference->conference = $id;
        $conference->name = trim($form->name->value);
        $conference->autojoin = true;
        $conference->call = (bool) $form->call->value;

        $conference->weight = (float) $form->weight->value;
        if (
            isset($form->directory)
        ) {
            $directory = trim($form->directory->value);

            $subscription = $this->me->subscriptions()
                ->spaces()
                ->where('server', $form->server->value)
                ->where('node', $form->node->value)
                ->first();

            if ($subscription) {
                $conference->directory = $directory;
                $conference->directory_weight = 1;

                if ($firstConference = $subscription->spaceRooms()
                    ->where('directory', $directory)
                    ->orderBy('directory_weight', 'asc')
                    ->first()
                ) {
                    $conference->directory_weight = $firstConference->directory_weight;
                } elseif ($maxDirectoryWeight = $subscription->spaceRooms()->max('directory_weight')) {
                    $conference->directory_weight = $maxDirectoryWeight + 1;
                }
            }
        }

        $this->xmpp(new SetRoom)
            ->setConference($conference)
            ->request();

        // Map all the affiliations from Pubsub to MUC
        $affiliations = Affiliation::where('server', $form->server->value)
            ->where('node', $form->node->value)
            ->pluck('affiliation', 'jid')
            ->toArray();

        $this->xmpp(new SetAffiliations)
            ->setTo($id)
            ->setAffiliations($affiliations)
            ->request();
    }

    public function ajaxAskEdit(string $conferenceId)
    {
        $conference = $this->me->session
            ->conferences()
            ->where('conference', $conferenceId)
            ->first();

        if ($conference && $conference->isFromSpace()) {
            $affiliation = Affiliation::where('server', $conference->space_server)
                ->where('node', $conference->space_node)
                ->where('jid', $this->me->id)
                ->first();

            if ($affiliation->affiliation == 'owner') {
                $this->dialog($this->view('_spacerooms_edit', [
                    'conference' => $conference,
                ]));
            }
        }
    }

    public function ajaxEdit(\stdClass $form)
    {
        $subscription = $this->me->subscriptions()
            ->spaces()
            ->where('server', $form->server->value)
            ->where('node', $form->node->value)
            ->first();

        if ($subscription && $conference = $subscription->spaceRooms()->where('conference', $form->conference->value)->first()) {
            $conference->name = $form->name->value;
            $conference->autojoin = true;

            $config = [
                'muc#roomconfig_roomname' => $form->name->value,
                'muc#roomconfig_pubsub' => $subscription->uri,

                // Just in case, we resend Group Chat configuration
                'muc#roomconfig_persistentroom' => 'true',
                'muc#roomconfig_changesubject' => 'false',
                'muc#roomconfig_membersonly' => 'true',
                'muc#roomconfig_whois' => 'anyone',
                'muc#roomconfig_publicroom' => 'false',
            ];

            if ($version = $this->me->session->version) {
                match ($version->name) {
                    'ejabberd' => $config += ['mam' => 'true'],
                    'Prosody' => $config += ['muc#roomconfig_enablearchiving' => 'true'],
                    default => null,
                };
            }

            $this->xmpp(new SetConfig)
                ->setTo($form->conference->value)
                ->setData($config)
                ->request();

            $this->xmpp(new SetRoom)
                ->setConference($conference)
                ->request();

            $this->xmpp(new SetSubject)
                ->setTo($form->conference->value)
                ->setSubject($form->subject->value)
                ->request();
        }
    }

    public function ajaxSetHierarchy(
        string $server,
        string $node,
        string $id,
        float $weight,
        ?string $directory = null,
        ?float $directoryWeight = 0
    ) {
        $subscription = $this->me->subscriptions()->space($server, $node)->first();

        if ($subscription && $conference = $subscription->spaceRooms()->where('conference', $id)->first()) {
            $conference->weight = $weight;
            $conference->directory = $directory;
            $conference->directory_weight = $directoryWeight;

            $this->xmpp(new SetRoom)
                ->setConference($conference)
                ->request();
        }
    }

    public function ajaxAskDestroy(string $server, string $node, string $id)
    {
        $subscription = $this->me->subscriptions()->space($server, $node)->first();

        if ($subscription && $conference = $subscription->spaceRooms()->where('conference', $id)->first()) {
            $this->dialog($this->view('_spacerooms_destroy', [
                'conference' => $conference,
                'server' => $server,
                'node' => $node,
            ]));
        }
    }

    public function ajaxDestroy(string $server, string $node, string $id)
    {
        $this->xmpp(new Destroy)
            ->setTo($id)
            ->request();

        $this->xmpp(new DeleteRoom)
            ->setTo($server)
            ->setNode($node)
            ->setId($id)
            ->request();
    }

    public function ajaxAskAddDirectory(string $server, string $node, float $lastDirectoryWeight)
    {
        $affiliation = Affiliation::where('server', $server)
            ->where('node', $node)
            ->where('jid', $this->me->id)
            ->first();

        if ($affiliation->affiliation == 'owner') {
            $this->dialog($this->view('_spacerooms_add_directory', [
                'server' => $server,
                'node' => $node,
                'weight' => $lastDirectoryWeight + 1
            ]));
        }
    }

    public function ajaxAddDirectory(\stdClass $form)
    {
        if (empty($form->title->value)) {
            $this->toast($this->__('chatrooms.empty_name'));

            return;
        }

        if (!validateServerNode($form->server->value, $form->node->value)) {
            return;
        }

        $subscription = $this->me->subscriptions()->space($form->server->value, $form->node->value)->first();

        if ($subscription) {
            if ($subscription->spaceRooms()->where('directory', $form->title->value)->exists()) {
                $this->toast($this->__('spaceinfo.directory_exists'));
                return;
            }

            $this->rpc('Dialog.clear');
            $this->rpc('MovimTpl.append', '#spacerooms_widget', $this->view('_spacerooms_new_directory', [
                'server' => $form->server->value,
                'node' => $form->node->value,
                'directory' => $form->title->value,
                'weight' => $form->weight->value,
            ]));
        }
    }

    public function ajaxAskEditDirectory(string $server, string $node, string $directory)
    {
        $affiliation = Affiliation::where('server', $server)
            ->where('node', $node)
            ->where('jid', $this->me->id)
            ->first();

        if ($affiliation->affiliation == 'owner') {
            $this->dialog($this->view('_spacerooms_edit_directory', [
                'server' => $server,
                'node' => $node,
                'directory' => $directory,
            ]));
        }
    }

    public function ajaxEditDirectory(\stdClass $form)
    {
        if (
            !validateServerNode($form->server->value, $form->node->value)
            || empty($form->directory->value)
            || empty($form->title->value)
        ) {
            return;
        }

        $subscription = $this->me->subscriptions()->space($form->server->value, $form->node->value)->first();

        if (! $subscription) {
            return;
        }

        foreach (
            $subscription->spaceRooms()
                ->where('directory', $form->directory->value)
                ->get() as $conference
        ) {
            $conference->directory = $form->title->value;

            $this->xmpp(new SetRoom)
                ->setConference($conference)
                ->request();
        }
    }

    public function ajaxAskDestroyDirectory(string $server, string $node, string $directoryId)
    {
        $affiliation = Affiliation::where('server', $server)
            ->where('node', $node)
            ->where('jid', $this->me->id)
            ->first();

        if ($affiliation->affiliation == 'owner') {
            $this->dialog($this->view('_spacerooms_destroy_directory', [
                'server' => $server,
                'node' => $node,
                'directory' => $directory,
            ]));
        }
    }

    public function ajaxDestroyDirectory(\stdClass $form)
    {
        $subscription = $this->me->subscriptions()->space($form->server->value, $form->node->value)->first();

        if (! $subscription) {
            return;
        }

        foreach (
            $subscription->spaceRooms()
                ->where('directory', $form->directory->value)
                ->get() as $conference
        ) {
            $conference->directory = null;
            $conference->directory_weight = null;

            $this->xmpp(new SetRoom)
                ->setConference($conference)
                ->request();
        }
    }

    public function ajaxSortDirectories(string $server, string $node, array $directories)
    {
        if (!validateServerNode($server, $node)) {
            return;
        }

        $subscription = $this->me->subscriptions()->space($server, $node)->first();

        if (! $subscription) {
            return;
        }

        foreach ($subscription->spaceRooms as $conference) {
            if (in_array($conference->directory, $directories)) {
                $conference->directory_weight = array_search($conference->directory, $directories) + 1;

                $this->xmpp(new SetRoom)
                    ->setConference($conference)
                    ->request();
            }
        }
    }

    public function prepareRoomCounter(Conference $conference)
    {
        return (new Rooms(user: $this->me, sessionId: $this->sessionId))
            ->prepareRoomCounter($conference, withAvatar: true);
    }

    private function getSpaceHTMLId(string $server, string $node): string
    {
        return cleanupId($server . $node);
    }
}

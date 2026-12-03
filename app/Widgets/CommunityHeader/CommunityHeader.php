<?php

namespace App\Widgets\CommunityHeader;

use App\Info;
use App\Post;
use Movim\Widget\Base;
use Moxl\Stanza\Space;
use Moxl\Xec\Action\Disco\Request;
use Moxl\Xec\Action\Pubsub\Subscribe;
use Moxl\Xec\Action\Pubsub\TestPostPublish;
use Moxl\Xec\Action\Pubsub\Unsubscribe;
use Moxl\Xec\Action\PubsubSubscription\Add as SubscriptionAdd;
use Moxl\Xec\Action\PubsubSubscription\Remove as SubscriptionRemove;
use Moxl\Xec\Payload\Packet;
use stdClass;

class CommunityHeader extends Base
{
    public function load()
    {
        $this->registerEvent('disco_request_handle', 'onDiscoRequest', 'community');
        $this->registerEvent('pubsub_testpostpublish_handle', 'onTestPublish');
        $this->registerEvent('pubsub_testpostpublish_error', 'onTestPublishError');
        $this->registerEvent('pubsub_setconfig_handle', 'onConfigSaved', 'community');

        $this->addjs('communityheader.js');
    }

    public function onDiscoRequest(Packet $packet)
    {
        $info = $packet->content;

        if ($info->type == Space::NAMESPACE) {
            $this->rpc('MovimUtils.redirect', $this->route(
                'space',
                [$info->server, $info->node]
            ));

            return;
        }

        if (
            $info->identities->contains('category', 'pubsub')
            && $info->identities->contains('type', 'leaf')
            && ! $info->isMicroblogCommentsNode()
        ) {
            $this->rpc('MovimTpl.fill', '#community_header', $this->prepareHeader($info->server, $info->node));
        }
    }

    public function onConfigSaved(Packet $packet)
    {
        $this->rpc('CommunityHeader.getMetadata');
    }

    public function onTestPublish(Packet $packet)
    {
        $this->rpc('MovimUtils.redirect', $this->route(
            'publish',
            [$packet->content['to'], $packet->content['node']]
        ));
    }

    public function onTestPublishError(Packet $packet)
    {
        $this->toast($this->__('publish.no_publication'));
    }

    public function ajaxGetMetadata(string $server, string $node)
    {
        if (! validateServerNode($server, $node)) {
            return;
        }

        $this->xmpp(new Request)
            ->setTo($server)
            ->setNode($node)
            ->request();
    }

    public function ajaxAskSubscribe(string $server, string $node)
    {
        if (! validateServerNode($server, $node)) {
            return;
        }

        $this->dialog($this->view('_communityheader_subscribe', [
            'server' => $server,
            'node' => $node,
            'info' => Info::where('server', $server)
                ->where('node', $node)
                ->first()
        ]));
    }

    public function ajaxSubscribe(stdClass $form, string $server, string $node)
    {
        if (! validateServerNode($server, $node)) {
            return;
        }

        $this->xmpp(new Subscribe)
            ->setTo($server)
            ->setNode($node)
            ->setFrom($this->me->id)
            ->setData(formToArray($form))
            ->query()
            ->then(function () use ($server, $node) {
                if ($node != Post::MICROBLOG_NODE) {
                    $this->ajaxGetMetadata($server, $node);
                }

                $this->toast($this->__('communityheader.followed'));
            }, function () {
                $this->toast($this->__('communityheader.subscription_unsupported'));
            });

        if ($form->share->value) {
            $this->xmpp(new SubscriptionAdd)
                ->setServer($server)
                ->setNode($node)
                ->setFrom($this->me->id)
                ->request();
        }
    }

    public function ajaxAskUnsubscribe(string $server, string $node)
    {
        if (! validateServerNode($server, $node)) {
            return;
        }

        $this->dialog($this->view('_communityheader_unsubscribe', [
            'server' => $server,
            'node' => $node,
            'info' => Info::where('server', $server)
                ->where('node', $node)
                ->first()
        ]));
    }

    public function ajaxUnsubscribe(string $server, string $node)
    {
        if (! validateServerNode($server, $node)) {
            return;
        }

        $subscriptions = $this->me->subscriptions()
            ->where('server', $server)
            ->where('node', $node)
            ->get();

        foreach ($subscriptions as $s) {
            $this->xmpp(new Unsubscribe)
                ->setTo($server)
                ->setNode($node)
                ->setSubid($s->subid)
                ->setFrom($this->me->id)
                ->query()
                ->then(function () use ($server, $node) {
                    if ($node != Post::MICROBLOG_NODE) {
                        $this->ajaxGetMetadata($server, $node);
                    }

                    $this->toast($this->__('communityheader.unfollowed'));
                });
        }

        $this->xmpp(new SubscriptionRemove)
            ->setServer($server)
            ->setNode($node)
            ->setFrom($this->me->id)
            ->request();
    }

    /*
     * Sic, doing this hack and wait to have a proper way to test it in the standard
     */
    public function ajaxTestPublish(string $server, string $node)
    {
        if (! validateServerNode($server, $node)) {
            return;
        }

        $this->xmpp(new TestPostPublish)
            ->setTo($server)
            ->setNode($node)
            ->request();
    }

    public function prepareHeader(string $server, string $node)
    {
        $view = $this->tpl();

        $info = Info::where('server', $server)
            ->where('node', $node)
            ->first();

        $view->assign('info', $info);
        $view->assign('subscription', $this->me->subscriptions()
            ->where('server', $server)
            ->where('node', $node)
            ->first());
        $view->assign('num', $info ?
            ($info->items > 0)
            ? $info->items
            : Post::where('server', $server)
            ->where('node', $node)
            ->count()
            : 0);
        $view->assign('node', $node);
        $view->assign('server', $server);

        return $view->draw('_communityheader');
    }

    public function display()
    {
        $this->view->assign('server', $this->get('s'));
        $this->view->assign('node', $this->get('n'));
    }
}

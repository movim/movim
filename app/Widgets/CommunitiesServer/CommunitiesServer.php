<?php

namespace App\Widgets\CommunitiesServer;

use App\Info;
use Movim\Widget\Base;
use Moxl\Xec\Action\Disco\Items;
use Moxl\Xec\Action\Disco\Request;
use Moxl\Xec\Action\Pubsub\Create;
use Moxl\Xec\Action\Pubsub\Delete;
use Moxl\Xec\Payload\Packet;
use Respect\Validation\Validator;

class CommunitiesServer extends Base
{
    public function load()
    {
        $this->registerEvent('disco_items_handle', 'onDisco');
        $this->registerEvent('disco_items_error', 'onDiscoError');
        $this->registerEvent('disco_items_errorremoteservernotfound', 'onRemoteServerNotFound');
        $this->registerEvent('disco_items_errorremoteservertimeout', 'onRemoteServerNotFound');
        $this->registerEvent('disco_request_handle', 'onDiscoRequest');
        $this->registerEvent('pubsub_create_handle', 'onCreate');

        $this->addjs('communitiesserver.js');
    }

    public function onCreate(Packet $packet)
    {
        $this->toast($this->__('communitiesserver.created'));

        [$server, $node] = array_values($packet->content);
        $this->ajaxDisco($server);
        $this->rpc('MovimUtils.reload', $this->route('community', [$server, $node]));
    }

    public function onRemoteServerNotFound(Packet $packet)
    {
        $view = $this->tpl();
        $view->assign('server', $packet->content);

        $this->rpc('MovimTpl.fill', '#communities_server', $view->draw('_communitiesserver_remoteservernotfound'));
    }

    public function onDisco(Packet $packet)
    {
        $server = $packet->content;

        $this->rpc('MovimTpl.fill', '#communities_server', $this->prepareCommunitiesServer($server));
    }

    public function onDiscoRequest(Packet $packet)
    {
        $info = $packet->content;

        if ($info && ! $info->isAccount() && $info->server && $info->node) {
            $this->rpc('MovimTpl.replace', '#' . cleanupId($info->server . $info->node), $this->prepareTicket($info));
        }
    }

    public function onDiscoError(Packet $packet)
    {
        $server = $packet->content;

        Info::where('server', $server)->delete();

        $this->rpc('MovimTpl.fill', '#communities_server', $this->prepareCommunitiesServer($server));

        $this->toast($this->__('communitiesserver.disco_error'));
    }

    public function ajaxDisco(string $server)
    {
        if (! validateServer($server)) {
            $this->toast($this->__('communitiesserver.disco_error'));

            return;
        }

        $r = $this->xmpp(new Request);
        $r->setTo($server)->request();

        $r = $this->xmpp(new Items);
        $r->setTo($server)->request();
    }

    /*
     * Seriously ? We need to put this hack because of buggy XEP-0060...
     */
    public function ajaxTestAdd(string $server)
    {
        if (! validateServer($server)) {
            return;
        }

        $uuid = generateUUID();

        $this->xmpp(new Create)
            ->setTo($server)
            ->setNode($uuid)
            ->setName('Test Node')
            ->query()
            ->then(function ($stanza) use ($server, $uuid) {
                if ($stanza['type'] == 'result') {
                    $this->dialog($this->view('_communitiesserver_add', [
                        'server' => $server
                    ]));

                    // We delete the test node we just created
                    $this->xmpp(new Delete)
                        ->setTo($server)
                        ->setNode($uuid)
                        ->query();
                }
            }, function () {
                $this->toast($this->__('communitiesserver.no_creation'));
            });
    }

    public function ajaxAddConfirm(string $server, \stdClass $form)
    {
        if (! validateServer($server)) {
            return;
        }

        $validate_name = Validator::stringType()->length(4, 80);
        if (! $validate_name->isValid($form->name->value)) {
            $this->toast($this->__('communitiesserver.name_error'));

            return;
        }

        $uri = slugify($form->name->value);

        if ($uri == '') {
            $this->toast($this->__('communitiesserver.name_error'));

            return;
        }

        $c = $this->xmpp(new Create);
        $c->setTo($server)
            ->setNode($uri)
            ->setName($form->name->value)
            ->request();
    }

    public function prepareCommunitiesServer(string $server)
    {
        $item = Info::where('server', $server)->where('node', '')->first();

        if (! $item || ! $item->isPubsubService()) {
            return;
        }

        $nodes = Info::where('infos.server', $server)
            ->where('infos.node', '!=', '')
            ->leftJoinSub(
                function ($query) use ($server) {
                    $query->selectRaw('max(published) as published, server, node')
                        ->from('posts')
                        ->where('posts.server', $server)
                        ->groupBy(['server', 'node']);
                },
                'recents',
                function ($join) {
                    $join->on('recents.server', 'infos.server')
                        ->on('recents.node', 'infos.node');
                }
            )->orderBy('published', 'desc')
            ->get(['infos.*', 'published']);

        // Lets push back the null content last
        $nodes = $nodes->reject(function ($node) {
            return $node->published == null;
        })
            ->merge(
                $nodes->filter(function ($node) {
                    return $node->published == null;
                })
            );

        $view = $this->tpl();
        $view->assign('item', $item);
        $view->assign('nodes', $nodes);
        $view->assign('server', $server);

        if (isset($item->name)) {
            $this->rpc('Notif.setTitle', $this->__('page.communities') . ' • ' . $item->name);
        }

        return $view->draw('_communitiesserver');
    }

    public function prepareTicket(Info $community)
    {
        $view = $this->tpl();
        $view->assign('community', $community);
        $view->assign('id', cleanupId($community->server . $community->node));

        return $view->draw('_communitiesserver_ticket');
    }

    public function display()
    {
        $this->view->assign('server', $this->get('s'));
    }
}

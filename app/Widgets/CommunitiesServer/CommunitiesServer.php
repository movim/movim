<?php

namespace App\Widgets\CommunitiesServer;

use App\Info;
use Movim\Widget\Base;
use Moxl\Stanza\Avatar;
use Moxl\Xec\Action\Disco\Items;
use Moxl\Xec\Action\Disco\Request;
use Moxl\Xec\Action\Pubsub\Create;
use Moxl\Xec\Action\Pubsub\Delete;
use Moxl\Xec\Action\Pubsub\GetItem;
use Respect\Validation\Validator;

use function React\Promise\Timer\sleep;

class CommunitiesServer extends Base
{
    public function load()
    {
        $this->addjs('communitiesserver.js');
    }

    public function ajaxDisco(string $server)
    {
        if (! validateServer($server)) {
            $this->toast($this->__('communitiesserver.disco_error'));

            return;
        }

        $this->xmpp(new Request)
            ->setTo($server)
            ->request();

        $this->xmpp(new Items)
            ->setTo($server)
            ->query()
            ->then(function () use ($server) {
                $this->rpc('MovimTpl.fill', '#communities_server', $this->prepareCommunitiesServer($server));

                $refreshCommunities = Info::where('server', $server)
                        ->whereCategory('pubsub')
                        ->whereType('leaf')
                        ->toRefresh()
                        ->get();

                foreach ($refreshCommunities as $refreshCommunity) {
                    $this->xmpp(new Request)
                        ->setTo($refreshCommunity->server)
                        ->setNode($refreshCommunity->node)
                        ->setParent($refreshCommunity->server)
                        ->query()
                        ->then(function () use ($refreshCommunity) {
                            $this->xmpp(new GetItem)
                                ->setTo($refreshCommunity->server)
                                ->setNode($refreshCommunity->node)
                                ->setId(Avatar::NODE_METADATA)
                                ->query()
                                ->always(function () use ($refreshCommunity) {
                                    // We wait a bit for the pictures to be processed
                                    sleep(2)->then(function () use ($refreshCommunity) {
                                        $refreshCommunity->refresh();
                                        $this->rpc(
                                            'MovimTpl.replace',
                                            '#' . cleanupId($refreshCommunity->server . $refreshCommunity->node),
                                            $this->prepareTicket($refreshCommunity)
                                        );
                                    });
                                });
                        });
                }
            }, function () use ($server) {
                Info::where('server', $server)->delete();
                $this->rpc('MovimTpl.fill', '#communities_server', $this->view('_communitiesserver_remoteservernotfound'));
                $this->toast($this->__('communitiesserver.disco_error'));
            });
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

        $node = slugify($form->name->value);

        if ($node == '') {
            $this->toast($this->__('communitiesserver.name_error'));
            return;
        }

        $this->xmpp(new Create)
            ->setTo($server)
            ->setNode($node)
            ->setName($form->name->value)
            ->query()
            ->then(function () use ($server, $node) {
                $this->toast($this->__('communitiesserver.created'));
                $this->ajaxDisco($server);
                $this->rpc('MovimUtils.reload', $this->route('community', [$server, $node]));
            });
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

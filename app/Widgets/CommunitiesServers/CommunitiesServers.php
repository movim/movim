<?php

namespace App\Widgets\CommunitiesServers;

use App\Info;
use Movim\Widget\Base;
use Moxl\Xec\Action\Disco\Items;
use Moxl\Xec\Action\Disco\Request;

class CommunitiesServers extends Base
{
    public function load()
    {
        $this->addjs('communitiesservers.js');
    }

    public function ajaxDiscoverServer()
    {
        $view = $this->tpl();
        $this->dialog($view->draw('_communitiesservers_discover_server'));
    }

    public function ajaxDisco(\stdClass $form)
    {
        $origin = $form->server->value;

        if (! validateServer($origin)) {
            $this->toast($this->__('communities.disco_error'));
            return;
        }

        $this->xmpp(new Request)
            ->setTo($origin)
            ->query()
            ->then(function () {
                $this->ajaxHttpGet();
            });

        $this->xmpp(new Items)
            ->setTo($origin)
            ->query()
            ->then(function () {
                $this->toast($this->__('communities.disco'));
                $this->ajaxHttpGet();
                $this->rpc('Dialog_ajaxClear');
            }, function (\Exception $error) {
                if ($error->getMessage() == 'errorRemoteServerNotFound') {
                    $this->toast($this->__('page.not_found'));
                    return;
                }

                $this->toast($this->__('communities.disco_error'));
            });
    }

    public function ajaxHttpGet()
    {
        $this->rpc('MovimTpl.fill', '#communities_servers', $this->prepareCommunities());
    }

    public function prepareCommunities()
    {
        $servers = Info::whereCategory('pubsub')
            ->whereType('service')
            ->where('node', '')
            ->restrictUserHost($this->me)
            ->orderBy('occupants', 'desc')
            ->where('server', 'not like', 'spaces.%')
            ->where('server', 'not like', 'comments.%')
            ->get();

        $view = $this->tpl();
        $view->assign('servers', $servers);

        return $view->draw('_communitiesservers');
    }
}

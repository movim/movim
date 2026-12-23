<?php

namespace App\Widgets\LiveAvatarConfig;

use App\Contact;
use Movim\Librairies\VRMHandler;
use Movim\Widget\Base;
use Moxl\Stanza\LiveAvatar;
use Moxl\Xec\Action\LiveAvatar\Set;
use Moxl\Xec\Action\Pubsub\SetConfig;

class LiveAvatarConfig extends Base
{
    public function load()
    {
        $this->addcss('liveavatarconfig.css');
        $this->addjs('liveavatarconfig.js');
    }

    public function ajaxGet()
    {
        $this->rpc('MovimTpl.fill', '#liveavatarconfig', $this->view('_liveavatarconfig'));

        $contact = Contact::find($this->me->id);

        if ($contact->vrm_file) {
            $vrmHandler = new VRMHandler;

            if ($vrmHandler->fromfilename($contact->vrm_file)) {
                $this->rpc('LiveAvatars.init', $vrmHandler->getUrl());
            }
        }
    }

    public function ajaxSet(string $filename)
    {
        $vrmHandler = new VRMHandler;

        if ($vrmHandler->fromFileName($filename)) {
            $this->xmpp(new SetConfig)
                ->setNode(LiveAvatar::XMLNS)
                ->setData(LiveAvatar::NODE_CONFIG)
                ->query()
                ->then(function () use ($vrmHandler) {
                    $this->xmpp(new Set)
                        ->setUrl($vrmHandler->getUrl())
                        ->setHash($vrmHandler->getHash())
                        ->query()
                        ->then(function () {
                            $this->toast($this->__('liveavatarconfig.set'));
                        });
                });
        }
    }
}

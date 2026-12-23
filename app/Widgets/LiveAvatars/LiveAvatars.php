<?php

namespace App\Widgets\LiveAvatars;

use App\Contact;
use Movim\Widget\Base;
use Moxl\Xec\Payload\Packet;

class LiveAvatars extends Base
{
    public function load()
    {
        //$this->addjs('GLTFLoader.js');
        //$this->addjs('three.module.js');
        //$this->addjs('three-vrm.module.min.js');
        $this->registerEvent('chatstate', 'onChatState', 'chat');
        $this->registerEvent('chatownstate', 'onChatOwnState', 'chat');
        $this->registerEvent('message', 'onMessage');

        $this->addjs('liveavatars.js');
        $this->addjsmodule('liveavatarsrenderer.js');
        $this->addcss('liveavatars.css');
    }

    public function onMessage(Packet $packet, ?int $who = 0)
    {
        $body = $packet->content->getRawOriginal('body');

        if (!$body) {
            return;
        }
        $emojis = extractEmojis($body);

        if (!empty($emojis) && $vrm = emojiToVRM($emojis[0])) {
            $this->rpc('LiveAvatars.mood', $vrm, $who);
        }
    }

    public function onChatState(Packet $packet)
    {
        if ($this->me->openChats()->where('jid', $packet->from)->count() > 0) {
            $this->rpc('LiveAvatars.typing', !empty($packet->content), 0);
        }
    }

    public function onChatOwnState(Packet $packet)
    {
        $this->rpc('LiveAvatars.typing', (bool)$packet->content, 1);
    }

    public function ajaxHttpGet(string $jid)
    {
        $this->rpc('MovimTpl.fill', '#liveavatars', $this->view('_liveavatars'));

        $ownVRMUrl = Contact::find($this->me->id)?->VRMUrl;
        $contactVRMUrl = Contact::find($jid)?->VRMUrl;

        if ($ownVRMUrl && $contactVRMUrl) {
            $this->rpc('LiveAvatars.init', $ownVRMUrl, $contactVRMUrl);
        } elseif ($ownVRMUrl) {
            $this->rpc('LiveAvatars.init', $ownVRMUrl);
        } elseif ($contactVRMUrl) {
            $this->rpc('LiveAvatars.init', $contactVRMUrl);
        }
    }

    public function ajaxHttpToggle(string $jid, bool $enable)
    {
        $this->me->openChats()
            ->where('jid', $jid)
            ->update(['live_avatars' => $enable]);
    }
}

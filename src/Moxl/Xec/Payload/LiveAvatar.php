<?php

namespace Moxl\Xec\Payload;

use App\Contact;
use Movim\Librairies\VRMHandler;
use Moxl\Stanza\LiveAvatar as StanzaLiveAvatar;
use Respect\Validation\Validator;

class LiveAvatar extends Payload
{
    public function handle(?\SimpleXMLElement $stanza = null, ?\SimpleXMLElement $parent = null)
    {
        $from = bareJid((string) $parent->attributes()->from);

        if (
            $stanza->items->item->{'live-avatar'}
            && $stanza->items->item->{'live-avatar'}->attributes()->xmlns == StanzaLiveAvatar::XMLNS
        ) {
            $vrmHandler = new VRMHandler;

            // The VRM already exists
            if ($vrmHandler->fromHash($stanza->items->item->{'live-avatar'}->hash)) {
                Contact::where('id', $from)->update(['vrm_file' => $vrmHandler->filename]);
                $this->deliver();
                return;
            }

            // We download the file
            if (Validator::url()->validate($stanza->items->item->{'live-avatar'}->url)) {
                $vrmHandler->fromUrl(
                    (string)$stanza->items->item->{'live-avatar'}->url,
                    (string)$stanza->items->item->{'live-avatar'}->hash
                )->then(function ($path) use ($vrmHandler, $from) {
                    Contact::where('id', $from)->update(['vrm_file' => $vrmHandler->filename]);
                    $this->deliver();
                });
            }
        }
    }
}

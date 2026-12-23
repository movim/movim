<?php

namespace Moxl\Stanza;

class LiveAvatar
{
    public const XMLNS = '{https://movim.eu}live_avatar';
    public const NODE_CONFIG = [
        'FORM_TYPE' => 'http://jabber.org/protocol/pubsub#publish-options',
        'pubsub#persist_items' => 'true',
        'pubsub#access_model' => 'open',
        'pubsub#notify_retract' => 'true',
    ];

    public static function set(string $url, string $hash)
    {
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $pubsub = $dom->createElementNS('http://jabber.org/protocol/pubsub', 'pubsub');

        $publish = $dom->createElement('publish');
        $publish->setAttribute('node', self::XMLNS);
        $pubsub->appendChild($publish);

        $item = $dom->createElement('item');
        $item->setAttribute('id', 'current');
        $publish->appendChild($item);

        $liveAvatar = $dom->createElement('live-avatar');
        $liveAvatar->setAttribute('xmlns', self::XMLNS);
        $item->appendChild($liveAvatar);

        $hashElement = $dom->createElement('hash', $hash);
        $hashElement->setAttribute('xmlns', 'urn:xmpp:hashes:2');
        $hashElement->setAttribute('algo', 'sha-256');
        $liveAvatar->appendChild($hashElement);

        $liveAvatar->appendChild($dom->createElement('url', $url));

        return $pubsub;
    }
}

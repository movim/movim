<?php

namespace Moxl\Stanza;

use Moxl\Utils;

class Avatar
{
    public const NODE_DATA = 'urn:xmpp:avatar:data';
    public const NODE_METADATA = 'urn:xmpp:avatar:metadata';
    public const CONTACT_BANNER = 'urn:xmpp:movim-banner:0';
    public const SPACE_AVATAR_METADATA = 'urn:xmpp:spaces:avatar:metadata:0';
    public const SPACE_BANNER_METADATA = 'urn:xmpp:spaces:banner:metadata:0';

    public static $nodeConfig = [
        'FORM_TYPE' => 'http://jabber.org/protocol/pubsub#publish-options',
        'pubsub#persist_items' => 'true',
        'pubsub#access_model' => 'open',
        'pubsub#send_last_published_item' => 'on_sub_and_presence',
        'pubsub#deliver_payloads' => 'true',
        'pubsub#max_items' => '1',
    ];

    public static function get(?string $node = null)
    {
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $pubsub = $dom->createElementNS('http://jabber.org/protocol/pubsub', 'pubsub');

        $items = $dom->createElement('items');
        $items->setAttribute('node', $node ? $node : self::NODE_DATA);
        $pubsub->appendChild($items);

        return $pubsub;
    }

    public static function set(string $data, ?string $node = null, ?bool $withPublishOption = true)
    {
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $pubsub = $dom->createElement('pubsub');
        $pubsub->setAttribute('xmlns', 'http://jabber.org/protocol/pubsub');

        $publish = $dom->createElement('publish');
        $publish->setAttribute('node', $node ? $node : self::NODE_DATA);
        $pubsub->appendChild($publish);

        $item = $dom->createElement('item');
        $item->setAttribute('id', $node ? self::NODE_DATA : sha1(base64_decode($data)));
        $publish->appendChild($item);

        $data = $dom->createElement('data', $data);
        $data->setAttribute('xmlns', self::NODE_DATA);
        $item->appendChild($data);

        if ($withPublishOption) {
            $publishOption = $dom->createElement('publish-options');
            $x = $dom->createElement('x');
            $x->setAttribute('xmlns', 'jabber:x:data');
            $x->setAttribute('type', 'submit');
            $publishOption->appendChild($x);

            Utils::injectConfigInX($x, self::$nodeConfig);

            $pubsub->appendChild($publishOption);
        }

        return $pubsub;
    }

    public static function setMetadata(
        string $data,
        ?string $url = null,
        ?string $node = null,
        ?string $itemId = null,
        ?int $width = 512,
        ?int $height = 512,
        bool $withPublishOption = true
    ) {
        $decoded = base64_decode($data);

        $dom = new \DOMDocument('1.0', 'UTF-8');
        $pubsub = $dom->createElement('pubsub');
        $pubsub->setAttribute('xmlns', 'http://jabber.org/protocol/pubsub');

        $publish = $dom->createElement('publish');
        $publish->setAttribute('node', $node ? $node : self::NODE_METADATA);
        $pubsub->appendChild($publish);

        $item = $dom->createElement('item');
        if ($itemId) {
            $item->setAttribute('id', $itemId);
        } else {
            $item->setAttribute('id', $node ? self::NODE_METADATA : sha1($decoded));
        }

        $publish->appendChild($item);

        $metadata = $dom->createElement('metadata');
        $metadata->setAttribute('xmlns', self::NODE_METADATA);
        $item->appendChild($metadata);

        $info = $dom->createElement('info');

        if ($url) {
            $info->setAttribute('url', $url);
        }

        $info->setAttribute('width', $width);
        $info->setAttribute('height', $height);
        $info->setAttribute('type', 'image/jpeg');
        $info->setAttribute('id', sha1($decoded));
        $info->setAttribute('bytes', strlen($decoded));
        $metadata->appendChild($info);

        if ($withPublishOption) {
            $publishOption = $dom->createElement('publish-options');
            $x = $dom->createElement('x');
            $x->setAttribute('xmlns', 'jabber:x:data');
            $x->setAttribute('type', 'submit');
            $publishOption->appendChild($x);

            Utils::injectConfigInX($x, self::$nodeConfig);

            $pubsub->appendChild($publishOption);
        }

        return $pubsub;
    }
}

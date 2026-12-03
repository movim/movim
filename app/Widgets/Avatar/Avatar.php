<?php

namespace App\Widgets\Avatar;

use App\Contact;
use Movim\Image;
use Movim\Widget\Base;
use Moxl\Xec\Action\Avatar\Get;
use Moxl\Xec\Action\Avatar\Set;
use Moxl\Xec\Payload\Packet;

class Avatar extends Base
{
    public function load()
    {
        $this->addcss('avatar.css');
        $this->addjs('avatar.js');

        $this->registerEvent('avatar_get_handle', 'onGetAvatar');
        $this->registerEvent('banner', 'onSetBanner');
        $this->registerEvent('avatar_set_errorfeaturenotimplemented', 'onMyAvatarError');
        $this->registerEvent('avatar_set_errorbadrequest', 'onMyAvatarError');
        $this->registerEvent('avatar_set_errornotallowed', 'onMyAvatarError');
        $this->registerEvent('avatar_set_errorpayloadtoobig', 'onPayloadTooBig');
    }

    public function onPayloadTooBig(Packet $packet)
    {
        $this->toast($this->__('avatar.too_big'));
    }

    public function onSetBanner(Packet $packet)
    {
        if ($packet->from == $this->me->id) {
            $this->rpc('Dialog_ajaxClear');
            $this->rpc('MovimTpl.fill', '#avatar', $this->prepareForm());
        }
    }

    public function onGetAvatar(Packet $packet)
    {
        $this->rpc('MovimTpl.fill', '#avatar', $this->prepareForm());
        $this->rpc('Dialog_ajaxClear');
        $this->toast($this->__('avatar.updated'));
    }

    public function onMyAvatarError()
    {
        $this->rpc('MovimTpl.fill', '#avatar', $this->prepareForm());
        $this->toast($this->__('avatar.not_updated'));
    }

    public function prepareForm()
    {
        $this->dialog($this->view('_avatar', [
            'me' => Contact::firstOrNew(['id' => $this->me->id])
        ]));
    }

    public function ajaxGetForm()
    {
        $this->dialog($this->view('_avatar_form', [
            'me' => Contact::firstOrNew(['id' => $this->me->id])
        ]));
    }

    public function ajaxGetBannerForm()
    {
        $this->dialog($this->view('_avatar_banner_form', [
            'me' => Contact::firstOrNew(['id' => $this->me->id])
        ]));
    }

    public function ajaxGetAvatar()
    {
        $this->xmpp(new Get)->setTo($this->me->id)->request();
    }

    public function ajaxHttpGetCurrent()
    {
        $this->rpc('MovimTpl.fill', '#avatar', $this->prepareForm());
    }

    public function ajaxSubmit($avatar)
    {
        if (empty($avatar->photobin->value)) {
            return;
        }

        $this->xmpp(new Set)->setData($avatar->photobin->value)->request();
    }

    public function ajaxBannerSubmit($banner)
    {
        if (empty($banner->photobin->value)) {
            return;
        }

        $key = $this->me->id . 'banner';

        $image = new Image;
        $image->fromBase64($banner->photobin->value);
        $image->setKey($key);
        $image->save(format: 'jpeg', quality: 60, directory: IMAGES_DIR);

        // Reload
        $image->load('jpeg', directory: IMAGES_DIR);

        $this->xmpp(new Set)
            ->setNode('urn:xmpp:movim-banner:0')
            ->setUrl(Image::getOrCreate($key, format: 'jpeg', noTime: true, directory: IMAGES_DIR))
            ->setWidthMetadata(1280)
            ->setHeightMetadata(320)
            ->setData($image->toBase())
            ->request();
    }
}

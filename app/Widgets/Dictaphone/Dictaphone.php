<?php

namespace App\Widgets\Dictaphone;

use Movim\Widget\Base;

class Dictaphone extends Base
{
    public function load()
    {
        $this->addjs('dictaphone.js');
        $this->addcss('dictaphone.css');
    }

    public function ajaxHttpGet()
    {
        if ($this->me?->hasUpload()) {
            $this->rpc('MovimTpl.fill', '#dictaphone', $this->view('_dictaphone'));
            $this->rpc('Dictaphone.init');
        }
    }
}

<?php

namespace Moxl\Xec\Action\LiveAvatar;

use Moxl\Stanza\LiveAvatar;
use Moxl\Xec\Action;

class Set extends Action
{
    protected string $_url;
    protected string $_hash;

    public function request()
    {
        $this->store();
        $this->iq(LiveAvatar::set(url: $this->_url, hash: $this->_hash), type: 'set');
    }
}

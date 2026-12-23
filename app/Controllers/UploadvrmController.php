<?php

namespace App\Controllers;

use Movim\Controller\Base;

class UploadvrmController extends Base
{
    public function load()
    {
        $this->raw = true;
        $this->session_only = true;
    }
}

<?php

/*
 * SPDX-FileCopyrightText: 2023 Jaussoin Timothée
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Movim;

/**
 * Spread the functions in time
 */
class Scheduler
{
    protected static $instance;
    private $_stack = [];
    private $_periodics = [];

    public static function getInstance()
    {
        if (! isset(self::$instance)) {
            self::$instance = new self;
        }

        return self::$instance;
    }

    public function start()
    {
        global $loop;

        $loop->addPeriodicTimer(0.5, function () {
            if (! empty($this->_stack)) {
                $key = key($this->_stack);
                call_user_func($this->_stack[$key]);
                unset($this->_stack[$key]);
            }
        });
    }

    public function append(string $key, callable $function)
    {
        $this->_stack[$key] = $function;
    }

    public function registerPeriodic(string $key, float $eachXSeconds, callable $function)
    {
        global $loop;
        if ($loop && !isset($this->_periodics[$key])) {
            $this->_periodics[$key] = $loop->addPeriodicTimer($eachXSeconds, $function);
        }
    }
}

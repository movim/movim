<?php

namespace Moxl\Xec;

use Moxl\Xec\Payload\Payload;
use React\Promise\Deferred;
use React\Promise\Promise;

abstract class Action extends Payload
{
    protected string $stanzaId;

    final public function store(?string $customId = null): string
    {
        $session = linker($this->sessionId)->session;

        // Generating the iq key.
        $this->stanzaId = $customId ?? \generateKey(12);

        $session->set('id', $this->stanzaId);
        $session->set($this->stanzaId, $this, true);
        $session->clean();

        return $this->stanzaId;
    }

    public function __call(string $name, mixed $args)
    {
        if (substr($name, 0, 3) == 'set') {
            $property = '_' . strtolower(substr($name, 3));

            if (array_key_exists(0, $args)) {
                $this->$property = $args[0];
            }

            return $this;
        }
    }

    public function error(string $errorId, ?string $message = null)
    {
    }

    abstract public function request();

    final public function query(): Promise
    {
        $this->deferred = new Deferred;
        $this->request();
        return $this->deferred->promise();
    }

    final public function maybeResolve(?\SimpleXMLElement $stanza = null): bool
    {
        if ($this->deferred) {
            $this->deferred->resolve($stanza);
            return true;
        }

        return false;
    }

    final public function maybeReject(string $errorId): bool
    {
        if ($this->deferred) {
            $this->deferred->reject(new \Exception($errorId));
            return true;
        }

        return false;
    }
}

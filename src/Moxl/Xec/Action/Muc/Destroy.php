<?php

namespace Moxl\Xec\Action\Muc;

use Moxl\Stanza\Muc;
use Moxl\Xec\Action;
use Moxl\Xec\Action\Bookmark2\Delete;

class Destroy extends Action
{
    protected $_to;

    public function request()
    {
        $this->store();
        $this->iq(Muc::destroy($this->_to), to: $this->_to, type: 'set');
    }

    public function handle(?\SimpleXMLElement $stanza = null, ?\SimpleXMLElement $parent = null)
    {
        // Remove the bookmark, otherwise the room is joined, and created, again later. The Spaces handle their rooms.
        $conference = $this->me->session->conferences()
            ->fromSpace(false)
            ->where('conference', $this->_to)
            ->first();

        if ($conference) {
            (new Delete($this->me, sessionId: $this->sessionId))
                ->setId($conference->conference)
                ->setVersion($conference->bookmarkversion)
                ->request();

            $this->me->session->conferences()->where('conference', $conference->conference)->delete();
        }

        $this->pack($this->_to);
        $this->deliver();
    }

    public function error(string $errorId, ?string $message = null)
    {
        $this->deliver();
    }
}

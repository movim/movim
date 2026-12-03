<?php

namespace Moxl\Xec\Action\Microblog;

use App\Post;
use Moxl\Stanza\Pubsub;
use Moxl\Stanza\PubsubAtom;
use Moxl\Xec\Action;

class CommentPublish extends Action
{
    public PubsubAtom $_atom;
    protected string $_to;
    protected string $_node;
    protected string $_parentid;

    public function __construct()
    {
        parent::__construct();
        $this->_atom = new PubsubAtom;
    }

    public function request()
    {
        $this->store();
        $this->iq(Pubsub::postPublish($this->_node, $this->_atom, false), to: $this->_to, type: 'set');
    }

    public function setTo($to)
    {
        $this->_to = $to;
        $this->_atom->to = $to;

        return $this;
    }

    public function setId(string $id)
    {
        $this->_node = Post::COMMENTS_NODE . '/' . $id;
        $this->_atom->node = $this->_node;

        return $this;
    }

    public function setTitle(string $title)
    {
        $this->_atom->title = $title;

        return $this;
    }

    public function setContent(string $content)
    {
        $this->_atom->content = $content;

        return $this;
    }

    public function setName(string $name)
    {
        $this->_atom->name = $name;

        return $this;
    }

    public function setFrom(string $from)
    {
        $this->_atom->jid = $from;

        return $this;
    }

    public function error(string $errorId, ?string $message = null)
    {
        $this->deliver();
    }
}

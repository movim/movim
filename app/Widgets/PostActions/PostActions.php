<?php

namespace App\Widgets\PostActions;

use App\Post as AppPost;
use App\Widgets\Post\Post;
use Movim\Widget\Base;
use Moxl\Xec\Action\Pubsub\Delete;
use Moxl\Xec\Action\Pubsub\PostDelete;
use Moxl\Xec\Payload\Packet;

class PostActions extends Base
{
    public function load()
    {
        $this->registerEvent('pubsub_postdelete_handle', 'onDelete');
        $this->addjs('postactions.js');
    }

    /** @var array<string, bool> nodeids of likes being removed, to pick the right toast */
    private static array $unliking = [];

    public function onDelete(Packet $packet)
    {
        [$server, $node, $id] = array_values($packet->content);

        if (str_starts_with($node, AppPost::COMMENTS_NODE)) {
            $this->toast($this->__(
                isset(self::$unliking[$id]) ? 'post.like_removed' : 'post.comment_deleted'
            ));

            if (isset(self::$unliking[$id])) {
                $parent = AppPost::where('commentnodeid', substr($node, strlen(AppPost::COMMENTS_NODE) + 1))->first();

                if (isset($parent)) {
                    $this->rpc(
                        'MovimTpl.fill',
                        '#' . cleanupId($parent->nodeid),
                        (new Post($this->me, sessionId: $this->sessionId))->preparePost($parent, false, true)
                    );
                }
            }

            unset(self::$unliking[$id]);
        } else {
            $this->toast($this->__('post.deleted'));
            $this->rpc(
                'PostActions.handleDelete',
                ($node == AppPost::MICROBLOG_NODE) ?
                    $this->route('news') :
                    $this->route('community', [$server, $node])
            );
        }

        $this->rpc('MovimTpl.remove', '#' . cleanupId($id));
    }

    public function ajaxLike(string $to, string $node, string $id)
    {
        $p = AppPost::where('server', $to)
            ->where('node', $node)
            ->where('nodeid', $id)
            ->first();

        if (! isset($p) || $p->isLiked($this->me)) {
            return;
        }

        $post = new Post($this->me, sessionId: $this->sessionId);
        $post->publishComment(AppPost::LIKE, $p->server, $p->node, $p->nodeid);
    }

    public function ajaxUnlike(string $to, string $node, string $id)
    {
        $p = AppPost::where('server', $to)
            ->where('node', $node)
            ->where('nodeid', $id)
            ->first();

        if (! isset($p)) {
            return;
        }

        $like = $p->likes->first(fn ($l) => $l->isMine($this->me));

        if (isset($like)) {
            $this->ajaxDeleteConfirm($like->server, $like->node, $like->nodeid);
        }
    }

    public function ajaxDelete($to, $node, $id)
    {
        $post = AppPost::where('server', $to)
            ->where('node', $node)
            ->where('nodeid', $id)
            ->first();

        if ($post) {
            $view = $this->tpl();

            $view->assign('post', $post);

            $this->dialog($view->draw('_postactions_delete'));
        }
    }

    public function ajaxDeleteConfirm($to, $node, $id)
    {
        $post = AppPost::where('server', $to)
            ->where('node', $node)
            ->where('nodeid', $id)
            ->first();

        if (isset($post)) {
            if ($post->isLike()) {
                self::$unliking[$post->nodeid] = true;
            }

            $this->xmpp(new PostDelete)
                ->setTo($post->server)
                ->setNode($post->node)
                ->setId($post->nodeid)
                ->request();

            if (! $post->isComment()) {
                $this->xmpp(new Delete)
                    ->setTo($post->commentserver)
                    ->setNode(AppPost::COMMENTS_NODE . '/' . $post->commentnodeid)
                    ->request();
            }
        }
    }

    public function preparePost($p)
    {
        return (new AppPost)->preparePost($p, false, true);
    }
}

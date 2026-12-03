<?php

namespace App\Widgets\Presence;

use App\Contact;
use App\Post;
use App\Presence as AppPresence;
use App\Subscription;
use App\Widgets\Chats\Chats;
use App\Widgets\Visio\Visio;
use Movim\Daemon\Session;
use Movim\Widget\Base;
use Moxl\Xec\Action\Avatar\Get;
use Moxl\Xec\Action\Blocking\Request;
use Moxl\Xec\Action\Carbons;
use Moxl\Xec\Action\Disco\Items;
use Moxl\Xec\Action\Presence\Away;
use Moxl\Xec\Action\Presence\Chat;
use Moxl\Xec\Action\Pubsub\GetItemsId;
use Moxl\Xec\Action\Pubsub\GetSubscriptions;
use Moxl\Xec\Action\PubsubSubscription\Get as GetPubsubSubscriptions;
use Moxl\Xec\Action\Roster\GetList;
use Moxl\Xec\Action\Version\Get as VersionGet;
use Moxl\Xec\Payload\Packet;

class Presence extends Base
{
    public function load()
    {
        $this->addcss('presence.css');
        $this->addjs('presence.js');
        $this->registerEvent('avatar_get_handle', 'onMyPresence');
        $this->registerEvent('mypresence', 'onMyPresence');
        $this->registerEvent('session_up', 'onSessionUp');
        $this->registerEvent('session_down', 'onSessionDown');
    }

    public function onSessionUp()
    {
        $this->xmpp(new Chat)->request();
    }

    public function onSessionDown()
    {
        $this->xmpp(new Away)->setLast(Session::DOWN_TIMER)->request();
    }

    public function onMyPresence(Packet $packet)
    {
        $this->rpc('MovimTpl.fill', '#presence_widget', $this->preparePresence());
    }

    public function start()
    {
        $this->rpc('Notif.inhibit', 15);

        if ($this->me->session->type == 'bind1') {
            // http://xmpp.org/extensions/xep-0280.html
            $this->xmpp(new Carbons\Enable)->request();
        }

        // We refresh the roster
        $this->xmpp(new GetList)->request();

        // We refresh the blocklist
        $this->xmpp(new Request)->request();

        // We refresh the server version
        $this->xmpp(new VersionGet)
            ->setTo($this->me->session->host)
            ->request();

        // We refresh the messages
        (new Chats(user: $this->me, sessionId: $this->sessionId))->ajaxGetMAMHistory();
        $this->ajaxServerCapsGet();
        $this->ajaxBookmarksGet();
        $this->ajaxPubsubSubscriptionsGet();
        $this->ajaxFeedRefresh();
        $this->ajaxServerDisco();
        $this->ajaxProfileRefresh();
        $this->ajaxGetFollowers();
        $this->onSessionUp();
    }

    public function ajaxAskLogout()
    {
        $view = $this->tpl();
        $this->dialog($view->draw('_presence_logout'));
    }

    public function ajaxLogout()
    {
        $this->rpc('Presence.clearQuick');

        $this->me->encryptedPasswords()->delete();

        if ($this->currentCall()?->isStarted()) {
            (new Visio(user: $this->me, sessionId: $this->sessionId))
                ->ajaxTerminate($this->currentCall()->jid, $this->currentCall()->id);
        }

        linker($this->me->session->id)->logout();
    }

    public function ajaxHttpGetPresence()
    {
        $html = $this->preparePresence();
        if ($html) {
            $this->rpc('MovimTpl.fill', '#presence_widget', $html);
        }
    }

    public function ajaxPubsubSubscriptionsGet()
    {
        // Spaces Subscritions
        $this->xmpp(new GetPubsubSubscriptions)
            ->setTo($this->me->id)
            ->setPEPNode(Subscription::SPACE_NODE)
            ->request();

        // Private Subscritions
        $this->xmpp(new GetPubsubSubscriptions)
            ->setTo($this->me->id)
            ->setPEPNode(Subscription::PRIVATE_NODE)
            ->request();

        // Public Subscritions
        $this->xmpp(new GetPubsubSubscriptions)
            ->setTo($this->me->id)
            ->setPEPNode(Subscription::PUBLIC_NODE)
            ->request();
    }

    // We get the server capabilities
    public function ajaxServerCapsGet()
    {
        $this->xmpp(new \Moxl\Xec\Action\Disco\Request)
            ->setTo($this->me->session->host)
            ->request();

        $this->xmpp(new \Moxl\Xec\Action\Disco\Request)
            ->setTo($this->me->id)
            ->request();
    }

    // We discover the server services
    public function ajaxServerDisco()
    {
        $this->xmpp(new Items)
            ->setTo($this->me->session->host)
            ->request();
    }

    // We refresh the profile
    public function ajaxProfileRefresh()
    {
        $this->xmpp(new Get)
            ->setTo($this->me->id)
            ->request();

        $this->xmpp(new \Moxl\Xec\Action\Vcard4\Get)
            ->setTo($this->me->id)
            ->request();
    }

    // We refresh the bookmarks
    public function ajaxBookmarksGet()
    {
        $this->xmpp(new \Moxl\Xec\Action\Bookmark2\Get)
            ->setTo($this->me->id)
            ->request();

        // Also get the old Bookmarks
        $this->xmpp(new \Moxl\Xec\Action\Bookmark2\Get)
            ->setTo($this->me->id)
            ->setVersion('0')
            ->request();
    }

    // We refresh our personnal feed
    public function ajaxFeedRefresh()
    {
        $this->xmpp(new GetItemsId)
            ->setTo($this->me->id)
            ->setNode(Post::MICROBLOG_NODE)
            ->request();
    }

    // We refresh the blog followers
    public function ajaxGetFollowers()
    {
        $this->xmpp(new GetSubscriptions)
            ->setTo($this->me->id)
            ->setNode(Post::MICROBLOG_NODE)
            ->setNotify(false)
            ->request();
    }

    public function ajaxHttpMenu()
    {
        $this->drawer('menu', $this->view('_presence_menu', [
            'contact' => $this->me->contact ?? new Contact,
            'presence' => AppPresence::where('resource', $this->me->session->resource)->firstOrNew(),
            'presencetxt' => getPresencesTxt(),
        ]), tiny: true);
    }

    public function preparePresence()
    {
        // If the user is still on a logued-in page after a daemon restart
        if ($this->me->id == false) {
            $this->rpc('MovimUtils.disconnect');

            return false;
        }

        return $this->view('_presence', [
            'me' => $this->me->contact ?? new Contact,
            'presence' => AppPresence::where('resource', $this->me->session->resource)->firstOrNew(),
            'presencetxt' => getPresencesTxt(),
        ]);
    }

    public function display()
    {
        $subMenuPages = ['configuration', 'admin', 'help'];

        if ($this->_view == 'contact' && $this->get('s') == $this->me->id) {
            array_push($subMenuPages, 'contact');
        }

        $this->view->assign('page', $this->_view);
        // $this->view->assign('submenu', !in_array($this->_view, $subMenuPages));
    }
}

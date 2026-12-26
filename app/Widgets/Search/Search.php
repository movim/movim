<?php

namespace App\Widgets\Search;

use App\Configuration;
use App\Contact;
use App\Info;
use App\Post;
use App\Widgets\ContactActions\ContactActions;
use App\Widgets\Post\Post as WidgetPost;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Database\Capsule\Manager as DB;
use Illuminate\Database\Eloquent\Collection;
use Movim\Librairies\XMPPtoForm;
use Movim\Widget\Base;
use Moxl\Xec\Action\AdHoc\Command;
use Moxl\Xec\Action\ExtendedChannelSearch\Search as RoomSearch;
use Respect\Validation\Validator;

class Search extends Base
{
    public function load()
    {
        $this->addjs('search.js');
        $this->addcss('search.css');
    }

    public function ajaxRequest(?bool $chatroomActions = false, ?bool $articlesOnly = false)
    {
        $this->drawer('search', $this->view('_search', [
            'chatroomactions' => $chatroomActions,
            'articlesonly' => $articlesOnly,
        ]), true);

        $this->rpc('Search.init', $articlesOnly);
    }

    public function ajaxHttpInitRoster()
    {
        $view = $this->tpl();
        $view->assign('contacts', $this->me->session->topContacts()
            ->with('presence.capability')
            ->get());

        $this->rpc('MovimTpl.fill', '#roster', $view->draw('_search_roster'));
        $this->rpc('Search.searchCurrent');
    }

    public function prepareSearch(string $key)
    {
        $view = $this->tpl();

        $key = str_replace(['#', 'xmpp:'], '', $key);

        if (Validator::stringType()->length(2, 64)->isValid($key)) {
            $view->assign('posts', new Collection);

            if ($this->me->hasPubsub()) {
                $tags = DB::table('post_tag')
                    ->select(DB::raw('count(*) as count, name'))
                    ->join('tags', 'tag_id', '=', 'tags.id')
                    ->whereIn('tag_id', function ($query) use ($key) {
                        $query->select('id')
                            ->from('tags')
                            ->where('name', 'like', '%' . strtolower($key) . '%');
                    })
                    ->groupBy('name')
                    ->orderBy('count', 'desc')
                    ->take(20)
                    ->get()
                    ->pluck('name', 'count');

                $view->assign('tags', $tags);

                $posts = Post::whereIn('id', function ($query) use ($key) {
                    $query->select('post_id')
                        ->from('post_tag')
                        ->whereIn('tag_id', function ($query) use ($key) {
                            $query->select('id')
                                ->from('tags')
                                ->where('name', 'like', '%' . strtolower($key) . '%');
                        });
                })
                    ->whereIn('id', function ($query) {
                        $filters = DB::table('posts')->where('id', -1);

                        $filters = Post::withMineScope($filters, $this->me);
                        $filters = Post::withFollowScope($filters, $this->me);

                        $query->select('id')->from(
                            $filters,
                            'posts'
                        );
                    })
                    ->orderBy('published', 'desc')
                    ->take(5)
                    ->get();

                $view->assign('posts', $posts);
            }

            $contacts = Contact::suggest($this->me)->limit(10)->get();

            if (validateJid($key) && $key != $this->me->id) {
                $contacts->prepend(Contact::firstOrNew(['id' => $key]));
            }

            $view->assign('contacts', $contacts);

            $communities = Info::whereRaw('lower(node) like ?', '%' . strtolower($key) . '%')
                ->whereRaw('lower(node) not like ?', 'urn:xmpp:microblog:0%')
                ->whereCategory('pubsub')
                ->whereType('leaf')
                ->where('pubsubaccessmodel', 'open')
                ->take(5)
                ->get();

            $view->assign('communities', $communities);

            if (! Configuration::get()->restrictsuggestions) {
                $this->xmpp(new RoomSearch)
                    ->setKeyword($key)
                    ->setMax(5)
                    ->enableGlobalSearch()
                    ->request();
            }

            return $view->draw('_search_results');
        }

        return $this->prepareEmpty();
    }

    public function prepareEmpty()
    {
        $view = $this->tpl();

        $users = Contact::suggest($this->me)
            ->limit(12)
            ->get();

        $view->assign('users', $users);

        return $view->draw('_search_results_empty');
    }

    public function ajaxSearch($key)
    {
        $this->rpc('MovimTpl.fill', '#results', $this->prepareSearch($key));
        $this->rpc('Search.searchClear');
    }

    public function ajaxChat(string $jid, bool $muc = false)
    {
        $contact = new ContactActions($this->me, sessionId: $this->sessionId);
        $contact->ajaxChat($jid, $muc);
    }

    /**
     * XEP-0401: ask the server for an invitation, or share our own address if it can't create one
     */
    public function ajaxInvite()
    {
        $this->xmpp(new Command)
            ->setTo($this->me->session->host)
            ->setNode('urn:xmpp:invite#invite')
            ->query()
            ->then(
                fn (\SimpleXMLElement $stanza) => $this->showInvitation($stanza),
                fn () => $this->showInvitation()
            );
    }

    private function showInvitation(?\SimpleXMLElement $stanza = null)
    {
        $form = isset($stanza->command->x)
            ? (new XMPPtoForm)->getArray($stanza->command->x)
            : [];

        $link = 'xmpp:' . $this->me->id . '?roster';
        $expire = null;

        if (str_starts_with($form['uri'] ?? '', 'xmpp:')) {
            $landingUrl = $form['landing-url'] ?? '';

            $link = preg_match('#^https?://#i', $landingUrl) && Validator::url()->isValid($landingUrl)
                ? $landingUrl
                : $form['uri'];

            // The registry of the XEP names this field "expiry"
            $expire = $form['expire'] ?? $form['expiry'] ?? null;
        }

        $this->dialog($this->view('_search_invite', [
            'link' => $link,
            'qrcode' => $this->prepareQrCode($link),
            'expire' => $expire && strtotime($expire) ? $this->prepareDate($expire) : null,
        ]));
    }

    private function prepareQrCode(string $content): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle(256), new SvgImageBackEnd)))
            ->writeString($content);

        // Drop the XML declaration, the SVG is inlined in the page
        return substr($svg, strpos($svg, '<svg'));
    }

    public function prepareTicket(Post $post)
    {
        return (new WidgetPost($this->me, sessionId: $this->sessionId))->prepareTicket($post);
    }

    public function prepareUsers($users)
    {
        $view = $this->tpl();

        $view->assign('presencestxt', getPresencesTxt());
        $view->assign('presences', getPresences());
        $view->assign('users', $users);

        return $view->draw('_search_results_contacts');
    }
}

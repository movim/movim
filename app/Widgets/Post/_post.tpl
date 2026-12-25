{if="!$public"}
    <header>
        <ul class="list middle">
            <li>
                <span class="on_mobile primary icon gray active" onclick="history.back();"
                    id="postcounter" {if="$counter > 0"}data-counter="{$counter}"{/if}>
                    <i class="material-symbols">arrow_back</i>
                </span>

                {if="$post->isMine($c->me) || $post->userOwner($c->me)"}
                    {if="$post->isEditable()"}
                        <span class="control icon active gray"
                              onclick="MovimUtils.reload('{$c->route('publish', [$post->server, $post->node, $post->nodeid])}')"
                              title="{$c->__('button.edit')}">
                            <a href="#" onclick="listIconClick(event)">
                                <i class="material-symbols">edit</i>
                            </a>
                        </span>
                    {/if}
                    <span class="control icon active gray"
                          onclick="PostActions_ajaxDelete('{$post->server}', '{$post->node}', '{$post->nodeid}')"
                          title="{$c->__('button.delete')}">
                        <a href="#" onclick="listIconClick(event)">
                            <i class="material-symbols">delete</i>
                        </a>
                    </span>
                {/if}

                <div>
                    <h3 class="line" title="{$post->title}">
                        {autoescape="off"}
                            {$post->title}
                        {/autoescape}
                    </h3>
                </div>
            </li>
        </ul>
    </header>
{/if}
<article class="block">
{if="($public && $post->open) || !$public"}
    <ul class="list thick">
        <li>
            {if="$repost"}
                {$contact = $repost}
            {else}
                {$contact = $post->contact}
            {/if}
            {if="$post->isMicroblog()"}
                {if="$post->contact"}
                    <span class="icon primary bubble">
                        <a href="#" onclick="Post_ajaxGetContact('{$contact->id}')">
                            <img src="{$contact->getPicture(\Movim\ImageSize::M)}">
                        </a>
                    </span>
                {else}
                    <span class="icon primary bubble color {$post->color}">
                        <a href="#" onclick="Post_ajaxGetContact('{$post->aid}')">
                            <i class="material-symbols">person</i>
                        </a>
                    </span>
                {/if}
            {else}
                {if="$post->info != null"}
                    <span class="primary icon bubble active"
                        onclick="MovimUtils.reload('{$c->route('community', [$post->server, $post->node])}')"
                    >
                        <img src="{$post->info->getPicture(\Movim\ImageSize::L)}"/>
                    </span>
                {else}
                    <span class="primary icon bubble color {$post->color} active"
                        onclick="MovimUtils.reload('{$c->route('community', [$post->server, $post->node])}')"
                    >
                        {$post->node|firstLetterCapitalize}
                    </span>
                {/if}
            {/if}
            {if="$public"}
                <span class="control icon active">
                    <a href="{$post->getLink(true)}">
                        <i class="material-symbols">chevron_right</i>
                    </a>
                </span>
            {/if}
            <div>
                {if="!$post->isBrief()"}
                    <p class="all" {if="$post->title != null"}title="{$post->title|strip_tags}"{/if}>
                        {autoescape="off"}
                            {$post->title|linkify|addEmojis}
                        {/autoescape}
                    </p>
                {else}
                    <p></p>
                {/if}
                <p title="{$c->prepareDate($post->published)}">
                    {if="$contact"}
                        {if="!$public"}
                            {if="!$post->isMicroblog()"}
                                <span class="icon bubble tiny">
                                    <img src="{$contact->getPicture()}">
                                </span>
                            {/if}
                            <a href="#" onclick="if (typeof Post_ajaxGetContact == 'function') { Post_ajaxGetContact('{$contact->id}'); } else { Group_ajaxGetContact('{$contact->id}'); } ">
                        {/if}
                            {$contact->truename}
                        {if="!$public"}</a>{/if} •
                    {elseif="$post->aname"}
                        {$post->aname} •
                    {/if}
                    {if="!$post->isMicroblog()"}
                        {if="!$public"}
                        <a href="#" onclick="MovimUtils.reload('{$c->route('community', $post->server)}')">
                        {/if}
                            {$post->server}
                        {if="!$public"}</a>{/if} /
                        {if="!$public"}
                        <a href="#" onclick="MovimUtils.reload('{$c->route('community', [$post->server, $post->node])}')">
                        {/if}
                            {$post->node}
                        {if="!$public"}</a>{/if} •
                    {/if}
                    {$c->prepareDate($post->published, true)}
                    {if="$post->isEdited()"}
                        <i class="material-symbols" title="{$c->prepareDate($post->updated)}">
                            edit
                        </i>
                    {/if}
                    {if="$post->contentcleaned && readTime($post->contentcleaned)"}
                        • {$post->contentcleaned|readTime}
                    {/if}
                    {$count = $post->user_views_count}
                    {if="$count > 2"}
                         • {$count} <i class="material-symbols">visibility</i>
                    {/if}
                </p>
                {if="$post->isBrief()"}
                    <p class="brief all">
                        {autoescape="off"}
                            {$post->title|linkify:true|nl2br|linkify|addEmojis}
                        {/autoescape}
                    </p>
                {/if}
            </div>
        </li>
    </ul>
{/if}

{if="$repost"}
    <ul class="list active middle">
        <li onclick="MovimUtils.reload('{$c->route('contact', $post->contact->jid)}');">
            <span class="primary icon bubble" style="background-image: url('{$post->contact->getPicture(\Movim\ImageSize::M)}');">
                <i class="material-symbols">loop</i>
            </span>
            <span class="control icon">
                <i class="material-symbols">chevron_right</i>
            </span>

            <div>
                <p>{$c->__('post.repost', $post->contact->truename)}</p>
                <p>{$c->__('post.see_profile', $post->contact->truename)}</p>
            </div>
        </li>
    </ul>
{/if}

<section dir="{if="$post->isRTL()"}rtl{else}ltr{/if}">
    <div>
        {if="$post->embeds->count() > 0"}
            {loop="$post->embeds"}
                <div class="video_embed shimmer">
                    <iframe class="spin" src="{$value->href}" frameborder="0" allowfullscreen></iframe>
                </div>
            {/loop}
        {elseif="$post->isShort()"}
            {loop="$post->pictures"}
                <img class="big_picture"
                     type="{$value->type}"
                     src="{$value->href}"
                     {if="!empty($value->title)"}
                         title="{$value->title}"
                         alt="{$value->title}"
                     {/if}
                />
            {/loop}
        {/if}
        {loop="$post->videos"}
            <video class="big_picture" controls preload="metadata" playsinline
                   type="{$value->type}"
                   src="{$value->href}">
            </video>
        {/loop}
        {autoescape="off"}
            {$post->getContent(true, $public)}
        {/autoescape}
    </div>
</section>

{autoescape="off"}
    {$c->preparePostReply($post)}
{/autoescape}

<footer>
    {autoescape="off"}
        {$c->preparePostLinks($post)}
    {/autoescape}

    {if="$post->tags()->count() > 0"}
        <ul class="list">
            <li>
                <div>
                    <p class="all">
                        {loop="$post->tags()->get()"}
                            <a class="chip outline active" href="#" onclick="MovimUtils.reload('{$c->route('tag', $value->name)}')">
                                <i class="material-symbols icon gray">tag</i>{$value->name}
                            </a>
                        {/loop}
                    </p>
                </div>
            </li>
        </ul>
    {/if}

    {if="!$public && $post->openlink && $post->openlink->url && (!defined('BASE_HOST') || $post->openlink->url.host != BASE_HOST)"}
        <ul class="list middle flex">
            <li class="block large">
                <span class="primary icon gray">
                    <i class="material-symbols">wifi_tethering</i>
                </span>
                <span class="control icon gray active" onclick="Preview.copyToClipboard('{$post->openlink->href}')">
                    <a href="#" onclick="listIconClick(event)">
                        <i class="material-symbols">content_copy</i>
                    </a>
                </span>
                <span class="control icon gray active" onclick="MovimUtils.openInNew('{$post->openlink->href}')">
                    <a href="#" onclick="listIconClick(event)">
                        <i class="material-symbols">open_in_new</i>
                    </a>
                </span>
                <div>
                    <p class="line">
                        {$c->__('post.public_yes')}
                    </p>
                    <p class="line">
                        <a href="#">{$post->openlink->url.host}</a>{if="array_key_exists('path', $post->openlink->url) && $post->openlink->url.path != '/'"}<span class="second sticked">{$post->openlink->url.path}</span>{/if}
                    </p>
                </div>
            </li>
        </ul>
    {/if}

    {if="$post->pictures->count() > 0 && !$post->isBrief() && !$post->isShort()"}
        <ul class="list">
            <li class="subheader">
                <div>
                    <p>
                        {$c->__('general.pictures')}
                        <span class="second">
                            {$post->pictures->count()}
                            <i class="material-symbols">image</i>
                        </span>
                    </p>
                </div>
            </li>
        </ul>
        <ul class="grid active">
            {loop="$post->pictures"}
                <li
                    {if="isset($value->title)"}
                        title="{$value->title}"
                    {/if}
                    {if="$public"}
                        style="background-image: url('{$value->href}')"
                        onclick="MovimUtils.openInNew('{$value->href}')"
                    {else}
                        onclick="Preview_ajaxHttpShow('{$value->href}')"
                        style="background-image: url('{$value->href|protectPicture}')"
                    {/if}
                >
                    <i class="material-symbols">visibility</i>
                </li>
            {/loop}
        </ul>
    {/if}

    {if="$public"}
        <div id="comments">
            {autoescape="off"}
                {$c->prepareComments($post, true)}
            {/autoescape}
        </div>
    {else}
        {if="$commentsdisabled"}
            {autoescape="off"}
                {$commentsdisabled}
            {/autoescape}
        {else}
            <div id="comments" class="spin"></div>
        {/if}

        {autoescape="off"}
            {$c->preparePreviousNext($post)}
        {/autoescape}
    {/if}

</footer>

</article>

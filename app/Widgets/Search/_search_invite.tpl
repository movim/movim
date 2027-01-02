<section id="search_invite">
    <h3>{$c->__('search.invite_title')}</h3>
    <br />
    <h4 class="gray">{$c->__('search.invite_text')}</h4>

    <div class="qrcode" role="img" aria-label="{$c->__('search.invite_qrcode')}">
        {autoescape="off"}{$qrcode}{/autoescape}
    </div>

    <form name="search_invite" onsubmit="return false;">
        <ul class="list">
            <li>
                <span class="primary icon gray">
                    <i class="material-symbols">link</i>
                </span>
                <span class="control icon active" onclick="Preview.copyToClipboard('{$link|echapJS}')">
                    <i class="material-symbols">content_copy</i>
                </span>
                <div>
                    <label for="invite_link">{$c->__('search.invite_link')}</label>
                    <input id="invite_link" readonly value="{$link}">
                    {if="$expire"}
                        <span class="supporting">{$c->__('search.invite_expire', $expire)}</span>
                    {/if}
                </div>
            </li>
        </ul>
    </form>
</section>
<footer>
    <button onclick="Dialog_ajaxClear()" class="button flat">
        {$c->__('button.close')}
    </button>
</footer>

<section>
    <h3>{$c->__('spaceinfo.invite_title')}</h3>
    <br />
    <h4 class="gray">{$c->__('spaceinfo.invite_text')}</h4>

    <form name="spacesinfo_invite">
        <div>
            <ul class="list">
                <li>
                    <span class="primary icon gray">
                        <i class="material-symbols">key</i>
                    </span>
                    <span class="control icon active" onclick="MovimUtils.copyToClipboard('{$subscription->uri}'); ChatActions_ajaxCopiedMessageText();">
                        <i class="material-symbols">content_copy</i>
                    </span>
                    <div>
                        <label for="title">{$c->__('spaceinfo.invite_uri_title')}</label>
                        <input name="title" value="{$subscription->uri}" readonly/>
                    </div>
                </li>
                <li>
                    <div>
                        <h3 style="text-align: center;">{$c->__('global.or')}</h3>
                    </div>
                </li>
                <li>
                    <span class="primary icon gray">
                        <i class="material-symbols">link</i>
                    </span>
                    <span class="control icon active" onclick="Preview.copyToClipboard('{$inviteUrl}')">
                        <i class="material-symbols">content_copy</i>
                    </span>
                    <div>
                        <label>{$c->__('room.invite_code')}</label>
                        <input readonly value="{$inviteUrl}">
                    </div>
                </li>
            </ul>
        </div>
    </form>
</section>
<footer>
    <button onclick="Dialog_ajaxClear()" class="button flat">
        {$c->__('button.close')}
    </button>
</footer>

<section>
    <ul class="list thick">
        <li>
            <span class="primary icon bubble">
                <img src="{$conference->getPicture(\Movim\ImageSize::M)}">
            </span>
            <div>
                <p class="line">{$conference->title}</p>
                <p>{$c->__('room.banned_add')}</p>
            </div>
        </li>
    </ul>
    <form name="bannedadd">
        <ul class="list">
            <li>
                <div>
                    <label for="jid">{$c->__('input.username')}</label>
                    <input type="text" name="jid" placeholder="username@server.com"/>
                </div>
            </li>
            <li>
                <div>
                    <label for="reason">{$c->__('room.reason')} ({$c->__('input.optional')})</label>
                    <textarea name="reason" placeholder="{$c->__('room.reason')}"></textarea>
                </div>
            </li>
        </ul>
    </form>
</section>
<footer>
    <button class="button flat" onclick="Dialog_ajaxClear()">
        {$c->__('button.close')}
    </button>
    <button
        class="button flat"
        onclick="RoomsUtils_ajaxAddBannedConfirm('{$conference->conference}', MovimUtils.formToJson('bannedadd'));">
        {$c->__('button.submit')}
    </button>
</footer>

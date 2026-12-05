<section>
    <form name="groupadd" onsubmit="return false;">
        <h3>{$c->__('communitiesserver.add', $server)}</h3>

        <div>
            <label for="name">{$c->__('communitiesserver.name')}</label>
            <input name="name" minlength="4" maxlength="80" placeholder="{$c->__('communitiesserver.name_example')}" type="text" required />
        </div>
    </form>
</section>
<footer>
    <button class="button flat" onclick="Dialog_ajaxClear()">
        {$c->__('button.close')}
    </button>
    <button
        class="button flat"
        onclick="CommunitiesServer_ajaxAddConfirm('{$server}', MovimUtils.formToJson('groupadd')); Dialog_ajaxClear();">
        {$c->__('button.add')}
    </button>
</footer>

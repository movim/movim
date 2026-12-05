<section>
    <h3>{$c->__('profile.info')}</h3>
    <form name="nickname" onsubmit="return false;">
        <div>
            <label for="nickname">{$c->__('general.nickname')}</label>
            <input name="nickname"
                id="nickname"
                type="text"
                pattern="[A-Za-z0-9\-_]+"
                {if="isset($me->nickname)"}
                    value="{$me->nickname}"
                {/if}
                placeholder="John_Bob1337"/>
        </div>
    </form>

    {if="isset($me->nickname)"}
        <ul class="list">
            <li>
                <span class="primary icon red">
                    <i class="main material-symbols">report</i>
                </span>
                <div>
                    <p class="line">{$c->__('config.change_nickname_title')}</p>
                    <p class="all">{$c->__('config.change_nickname_text')}</p>
                </div>
            </li>
        </ul>
    {/if}
</section>
<footer>
    <button onclick="Dialog_ajaxClear();" class="button flat">
        {$c->__('button.close')}
    </button>
    <button onclick="Config_ajaxSaveNickname(document.querySelector('form[name=nickname] input#nickname').value)" class="button flat">
        {$c->__('button.save')}
    </button>
</footer>

<section>
    <ul class="list thick">
        <li>
            <span class="control icon active white divided" onclick="Notifications_ajaxDeleteContact('{$roster->jid|echapJS}')"
                title="{$c->__('button.delete')}">
                <i class="material-symbols">delete</i>
            </span>
            <div>
                <p>{$c->__('edit.title')}</p>
                <p>{$roster->jid}</p>
            </div>
        </li>
    </ul>
    <form name="manage">
        <div>
            <ul class="list">
                <li>
                    <div>
                        <label for="alias">{$c->__('edit.alias')}</label>
                        <input
                            name="alias"
                            id="alias"
                            placeholder="{$c->__('edit.alias')}"
                            {if="$roster->name"}
                                value="{$roster->name}"
                            {else}
                                value="{$roster->truename}"
                            {/if}"/>
                    </div>
                </li>
                <li>
                    <div>
                        <datalist id="group_list" style="display: none;">
                            {if="is_array($groups)"}
                                {loop="$groups"}
                                    <option value="{$value ?? ''}"/>
                                {/loop}
                            {/if}
                        </datalist>
                        <label for="group">{$c->__('edit.group')}</label>
                        <input
                            name="group"
                            list="group_list"
                            id="group"
                            placeholder="{$c->__('edit.group')}"
                            value="{$roster->group ?? ''}"/>
                    </div>
                </li>
            </ul>
        </div>

        <input type="hidden" name="jid" value="{$roster->jid}"/>
    </form>
</section>
<footer>
    <button onclick="Dialog_ajaxClear()" class="button flat">
        {$c->__('button.cancel')}
    </button>
    <button
        name="submit"
        class="button flat"
        onclick="ContactHeader_ajaxEditSubmit(MovimUtils.formToJson('manage')); Dialog_ajaxClear()">
        {$c->__('button.save')}
    </button>
</footer>

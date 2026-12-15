<section>
    <ul class="list thick">
        <li>
            <span class="primary icon bubble">
                <img src="{$conference->getPicture(\Movim\ImageSize::M)}">
            </span>
            <div>
                <p class="line">{$conference->title}</p>
                <p>{$c->__('room.invite')}</p>
            </div>
        </li>
    </ul>
    <form name="invite">
        <input type="hidden" value="{$conference->conference}" name="to" id="to"/>
        <datalist id="contact_list">
            {loop="$contacts"}
                <option value="{$value}"/>
            {/loop}
        </datalist>
        <ul class="list middle">
            <li>
                <span class="primary icon gray">
                    <i class="material-symbols">person_add</i>
                </span>
                <div>
                    <label>{$c->__('roster.add_contact_info1')}</label>
                    <input
                        name="invite"
                        list="contact_list"
                        id="invite"
                        required
                        placeholder="user@server.tld"/>
                </div>
            </li>
            {if="!$conference->isGroupChat()"}
                <li>
                    <div>
                        <h3 style="text-align: center;">{$c->__('global.or')}</h3>
                    </div>
                </li>
                <li>
                    <span class="primary icon gray">
                        <i class="material-symbols">link</i>
                    </span>
                    <span class="control icon gray active" onclick="Preview.copyToClipboard('{$c->route('login', $invite->code)}')">
                        <i class="material-symbols">content_copy</i>
                    </span>
                    <div>
                        <label>{$c->__('room.invite_code')}</label>
                        <input readonly value="{$c->route('login', $invite->code)}">
                    </div>
                </li>
            {/if}
        </ul>
    </section>
    <footer>
        <button class="button flat" onclick="Dialog_ajaxClear()">
            {$c->__('button.cancel')}
        </button>
        <button
            class="button flat"
            onclick="RoomsUtils_ajaxInvite(MovimUtils.formToJson('invite'));">
            {$c->__('button.invite')}
        </button>
    </footer>
</div>

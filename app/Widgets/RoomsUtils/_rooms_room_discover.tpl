<section>
    <ul class="list thick">
        <li>
            <span class="primary icon gray">
                <i class="material-symbols">input</i>
            </span>
            <div>
                <p>{$c->__('chatrooms.join_custom')}</p>
                {if="$room"}
                    <p class="line">{$room}</p>
                {else}
                    <p>{$c->__('chatrooms.discover')}</p>
                {/if}
            </div>
        </li>
    </ul>

    <form name="rooms_discover">
        {if="$room == null"}
            <ul class="list">
                {if="$gateways->isNotEmpty() && !isset($conference)"}
                    <li>
                        <span class="primary icon gray">
                            <i class="material-symbols">view_list</i>
                        </span>
                        {$group = null}
                        <div>
                            <div class="select">
                                <label>{$c->__('chatrooms.type_room')}</label>
                                <select onchange="RoomsUtils_ajaxDiscoGateway(this.value)">
                                    <option value="">{$c->__('chatrooms.default_room')}</option>
                                    {loop="$gateways"}
                                        {if="$group != $value->parent"}
                                            {if="$group != null"}
                                                </optgroup>
                                            {/if}
                                            <optgroup label="{$value->parent}">
                                        {/if}
                                        <option value="{$value->server}">
                                            {if="!empty($value->name)"}
                                                {$value->name} -
                                            {/if}
                                            {$value->server}
                                        </option>
                                        {$group = $value->parent}
                                    {/loop}
                                    {if="$group != null"}
                                        </optgroup>
                                    {/if}
                                </select>
                            </div>
                        </div>
                    </li>
                {/if}

                <datalist id="suggestions"></datalist>

                <li id="gateway_rooms"></li>
                <li id="bookmarkmucadd_jid">
                    <span class="primary icon gray">
                        <i class="material-symbols">chat_bubble</i>
                    </span>
                    <span class="control icon gray active" >
                        <i class="material-symbols">search</i>
                    </span>
                    <div>
                        <label>{$c->__('chatrooms.id')}</label>
                        <input
                            name="jid"
                            {if="isset($mucservice)"}
                                placeholder="chatroom@{$mucservice->server}"
                            {else}
                                placeholder="chatroom@server.com"
                            {/if}
                            type="email"
                            list="suggestions"
                            oninput="Rooms.cleanId(this); Rooms.suggest(); MovimUtils.addClass('#rooms_discover_add', 'disabled')"
                            onblur="RoomsUtils_ajaxDiscoRoom(this.value)"
                            required />
                    </div>
                </li>
            </ul>
        {else}
            <input type="hidden" name="jid" value="{$room}">
        {/if}
    </form>

    <div id="rooms_discover_result"></div>
</section>
<footer>
    <button onclick="Dialog_ajaxClear()" class="button flat">
        {$c->__('button.cancel')}
    </button>
    <button id="rooms_discover_add"
        onclick="RoomsUtils_ajaxAdd(document.querySelector('form[name=rooms_discover] input[name=jid]').value);"
        class="button color green disabled">
        {$c->__('button.add')}
    </button>
</footer>

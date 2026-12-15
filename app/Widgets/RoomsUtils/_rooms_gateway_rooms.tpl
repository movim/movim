<span class="primary icon gray">
    <i class="material-symbols">chat_bubble</i>
</span>
<div>
    <div class="select">
        <label>{$c->__('chatrooms.gateway_room')}</label>
        <select onchange="Rooms.selectGatewayRoom(this.value)">
            {$group = null}
            {loop="$rooms"}
                {if="$group != $value->parent"}
                    {if="$group != null"}
                        </optgroup>
                    {/if}
                    <optgroup {if="$value->parent != null"} label="{$value->parent}"{/if}>
                {/if}
                <option value="{$key}">
                    {$value->name}
                </option>
                {$group = $value->parent}
            {/loop}
            {if="$group != null"}
                </optgroup>
            {/if}
        </select>
    </div>
</div>

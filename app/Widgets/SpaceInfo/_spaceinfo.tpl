
<header class="big top color {$subscription->info->color}"
    style="background-image: url('{$subscription->info->getBanner(\Movim\ImageSize::B)}');">
    <ul class="list thick">
        <li>
            <span class="primary icon bubble space">
                <img src="{$subscription->info->getPicture(placeholder: $subscription->info->name)}">
            </span>
            {if="$subscription->info"}
                <span class="control icon active white" onclick="SpaceInfo_ajaxInvite('{$subscription->server}', '{$subscription->node}')"
                    title="{$c->__('spaceinfo.invite_title')}">
                    <i class="material-symbols">person_add</i>
                </span>
            {/if}
            <span class="control icon active white divided" onclick="SpaceInfo_ajaxEditMember('{$subscription->server}', '{$subscription->node}')"
                title="{$c->__('spaceinfo.config_title')}">
                <i class="material-symbols">tune</i>
            </span>
            <div>
                <p class="line">
                    {autoescape="off"}{$subscription->info->name|addEmojis}{/autoescape}
                </p>
                <p class="line two" {if="!empty($subscription->info->description)"}title="{$subscription->info->description}"{/if}>
                    {if="!empty($subscription->info->description)"}
                        {autoescape="off"}{$subscription->info->description|addEmojis}{/autoescape}
                    {else}
                        {$subscription->info->server}
                    {/if}
                </p>
            </div>
        </li>
    </ul>
</header>

<ul class="list divided">
    <li class="subheader">
        {if="$edit"}
            <span class="control icon gray active" onclick="SpaceInfo_ajaxGetConfig('{$subscription->server}', '{$subscription->node}')"
                title="{$c->__('spaceinfo.admin_title')}">
                <i class="material-symbols">settings</i>
            </span>
            <span class="control icon gray active" onclick="SpaceRooms_ajaxAskAddDirectory('{$subscription->server}', '{$subscription->node}', SpaceRooms.lastDirectoryWeight())"
                title="{$c->__('spaceinfo.add_room_title')}">
                <i class="material-symbols">create_new_folder</i>
            </span>
            <span class="control icon gray active" onclick="SpaceRooms_ajaxAskAdd('{$subscription->server}', '{$subscription->node}')"
                title="{$c->__('spaceinfo.add_room_title')}">
                <i class="material-symbols">add</i>
            </span>
        {/if}
        <div>
            <p class="line">
                {if="$subscription->info"}
                    <span class="second">
                        {$subscription->info->occupants}
                        <i class="material-symbols">people</i>
                    </span>
                {/if}
                <span class="second notify">
                    {if="$subscription->notify == 'never'"}
                        •
                        <i class="material-symbols">notifications_off</i>
                        {$c->__('room.notify_never')}
                    {elseif="$subscription->notify == 'on-mention'"}
                        •
                        <i class="material-symbols">notification_important</i>
                        {$c->__('room.notify_mentioned')}
                    {elseif="$subscription->notify == 'always'"}
                        •
                        <i class="material-symbols">notifications_active</i>
                        {$c->__('room.notify_always')}
                    {/if}
                </span>
            </p>
        </div>
    </li>
    <li id="spaceinfo_pendings"></li>
</ul>

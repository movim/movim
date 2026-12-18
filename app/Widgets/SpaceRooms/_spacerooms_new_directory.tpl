<li class="subheader" data-directory="{$directory}" data-weight="{$weight}">
    <div>
        <div class="controls">
            <span class="control icon gray active edition" onclick="SpaceRooms_ajaxAskAdd('{$server}', '{$node}', '{$directory}')"
                title="{$c->__('spaceinfo.add_room_title')}">
                <i class="material-symbols">add</i>
            </span>
        </div>
        <p>
            <span class="second">
                <i class="material-symbols">create_new_folder</i>
                {$directory}
            </span>
        </p>
    </div>
</li>
<li class="empty">
    <ul class="list thick">
        <li>
            <span class="primary icon gray">
                <i class="material-symbols">swipe_vertical</i>
            </span>
            <div>
                <p></p>
                <p class="line two">{$c->__('spaceinfo.empty_directory')}</p>
                <p class="line two">
                    <a href="#" onclick="SpaceRooms_ajaxAskAdd('{$server}', '{$node}', '{$directory}')">
                        {$c->__('spaceinfo.add_room_title')}
                    </a>
                </p>
            </div>
        </li>
    </ul>
</li>

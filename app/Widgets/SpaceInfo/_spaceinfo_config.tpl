<section class="scroll">
    <header class="big top color {$subscription->info->color}"
        style="background-image: url('{$subscription->info->getBanner(\Movim\ImageSize::XL)}');">
        <ul class="list thick">
            <li class="block">
                <span class="primary icon bubble gray">
                    <img src="{$subscription->info->getPicture(placeholder: $subscription->info->name)}">
                </span>
                <div>
                    <a class="button color transparent active" onclick="SpaceInfo_ajaxGetAvatar('{$subscription->server}', '{$subscription->node}'); Drawer.clear('spaceinfo_config');" title="{$c->__('button.edit')}">
                        <i class="material-symbols">person_edit</i>
                    </a>

                    <a class="button color transparent oppose active" onclick="SpaceInfo_ajaxGetBanner('{$subscription->server}', '{$subscription->node}'); Drawer.clear('spaceinfo_config');" title="{$c->__('button.edit')}">
                        <i class="material-symbols">landscape_2</i>
                    </a>
                </div>
            </li>
        </ul>
    </header>
    <form name="spaceinfo_config" oninput="MovimUtils.formSetDirty('spaceinfo_config')">
        <div>
            <ul class="list">
                <li>
                    <span class="primary icon gray">
                        <i class="material-symbols">short_text</i>
                    </span>
                    <div>
                        <label for="pubsub#title">{$c->__('general.name')}</label>
                        <input id="pubsub#title" name="pubsub#title" label="{$c->__('general.name')}"
                            placeholder="{$c->__('general.name')}" type="text-single"
                            value="{$config['pubsub#title']}">
                    </div>
                </li>
                <li>
                    <span class="primary icon gray">
                        <i class="material-symbols">notes</i>
                    </span>
                    <div>
                        <label for="pubsub#description">{$c->__('communityconfig.description')}</label>
                        <textarea id="pubsub#description" name="pubsub#description"
                                placeholder="{$c->__('communityconfig.description')}">{if="isset($config['pubsub#description'])"}{$config['pubsub#description']}{/if}</textarea>
                    </div>
                </li>
            </ul>
        </div>
    </form>
    <div id="spaceinfo_affiliations"></div>
    <br />
</section>
<hr />
<footer>
    <button onclick="SpaceInfo_ajaxAskDestroy('{$subscription->server}', '{$subscription->node}'); Drawer.clear('spaceinfo_config');"
        class="button flat">
        {$c->__('button.destroy')}
    </button>
    <button onclick="SpaceInfo_ajaxSetConfig('{$subscription->server}', '{$subscription->node}', MovimUtils.formToJson('spaceinfo_config'));
        SpaceInfo_ajaxSetAffiliations('{$subscription->server}', '{$subscription->node}', MovimUtils.formToJson('spaceinfo_affiliations'));
        Drawer.clear('spaceinfo_config');"
       class="button flat oppose green color">
        {$c->__('button.save')}
    </button>
    <button onclick="Drawer.clear('spaceinfo_config');" class="button flat oppose">
        {$c->__('button.close')}
    </button>
</footer>

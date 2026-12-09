<div id="spacejoin_widget" style="background-image: url('{$space->getBanner(\Movim\ImageSize::B)}');">
    <div class="dialog">
        <section>
            <header class="big top color {$space->color}"
                style="background-image: url('{$space->getBanner(\Movim\ImageSize::B)}');">
                <ul class="list thick">
                    <li>
                        <span class="primary icon bubble space">
                            <img src="{$icon}">
                        </span>
                        <div>
                            <p class="line">{autoescape="off"}{$space->name|addEmojis}{/autoescape}</p>
                            {if="$space->description"}
                                <p class="line two">{autoescape="off"}{$space->description|addEmojis}{/autoescape}</p>
                            {/if}
                        </div>
                    </li>
                </ul>
            </header>

            <ul class="list">
                <li>
                    <span class="primary icon gray">
                        <i class="material-symbols">info</i>
                    </span>
                    <div>
                        <p>
                            <i class="material-symbols">people</i>
                            {$c->__('communitydata.members', $space->occupants)}
                        </p>
                        <p>
                            {if="$space->pubsubaccessmodel == 'authorize'"}
                                {$c->__('spaceinfo.invite_text')}
                            {/if}
                        </p>
                    </div>
                </li>
                <li>
            </ul>
            <br />
            <hr />
            <form>
                <ul class="list middle">
                    <li>
                        <span class="primary icon gray">
                            <i class="material-symbols">group_add</i>
                        </span>
                        <span class="control icon active" onclick="MovimUtils.copyToClipboard('{$space->uri}'); Toast.send('{$c->__('chatactions.copied_text')}')">
                            <i class="material-symbols">content_copy</i>
                        </span>

                        <div>
                            <label for="title">{$c->__('spaceinfo.invite_key')}</label>
                            <input name="title" value="{$space->uri}" readonly="">
                            <span class="supporting"><i class="material-symbols">lightbulb</i> {$c->__('spaceinfo.join_text')}</span>
                        </div>
                    </li>
                    <li>
                        <div>
                            <p class="center">
                                <a class="button flat color" href="{$loginUrl}">
                                    {$c->__('spaceinfo.login_join')}
                                </a>
                            </p>
                        </div>
                    </li>
                </ul>
            </form>
        </section>
    </div>
</div>

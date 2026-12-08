{if="$me->hasPubsub(false)"}
<form name="vcard4" id="vcard4form">
    <div>
        <ul class="list">
            <li>
                <span class="primary icon gray" aria-hidden="true">
                    <i class="material-symbols">face</i>
                </span>
                <div>
                    <label for="fn">{$c->__('general.name')}</label>
                    <input dir="auto" type="text" name="fn" value="{$contact->fn ?? ''}" placeholder="{$c->__('general.name')}">
                </div>
            </li>
            <li>
                <span class="primary" aria-hidden="true"></span>
                <div>
                    <label for="name">{$c->__('general.nickname')}</label>
                    <input dir="auto" type="text" name="name" value="{$contact->name ?? ''}" placeholder="{$c->__('general.nickname')}">
                    <span class="supporting"><i class="material-symbols">lightbulb</i> {$c->__('vcard.nickname_info')}</span>
                </div>
            </li>
            <li>
                <span class="primary icon gray" aria-hidden="true">
                    <i class="material-symbols">id_card</i>
                </span>
                <div>
                    <label for="pronouns">{$c->__('general.pronouns')}</label>
                    <input type="text" name="pronouns" value="{$contact->pronouns ?? ''}" placeholder="{$c->__('general.pronouns_example')}">
                </div>
            </li>
            <li>
                <span class="primary icon gray" aria-hidden="true">
                    <i class="material-symbols">email</i>
                </span>
                <div>
                    <label for="fn">{$c->__('general.email')}</label>
                    <input type="email" name="email" value="{$contact->email ?? ''}" placeholder="{$c->__('general.email')}">
                </div>
            </li>
            <li>
                <span class="primary icon gray" aria-hidden="true">
                    <i class="material-symbols">cake</i>
                </span>
                <div>
                    <label for="date">{$c->__('general.date_of_birth')}</label>
                    <input type="date" name="date" value="{$contact->getDate() ?? ''}" placeholder="YYYY-M-MDD-MM">
                </div>
            </li>
            <li>
                <span class="primary icon gray" aria-hidden="true">
                    <i class="material-symbols">link</i>
                </span>
                <div>
                    <label for="url">{$c->__('general.website')}</label>
                    <input type="url" name ="url" value="{$contact->url ?? ''}" placeholder="https://mywebsite.com/">
                </div>
            </li>
            <li>
                <span class="primary icon gray" aria-hidden="true">
                    <i class="material-symbols">short_text</i>
                </span>
                <div>
                    <label for="desc">{$c->__('general.about')}</label>
                    <textarea dir="auto" name="desc" id="desctext" placeholder="{$c->__('general.about')}" style="min-height: 3rem;">{$desc ?? ''}</textarea>
                </div>
            </li>
            <li>
                <span class="primary icon gray" aria-hidden="true">
                    <i class="material-symbols">place</i>
                </span>
                <div>
                    <label for="url">{$c->__('position.locality')}</label>
                    <input dir="auto" type="text" name ="locality" class="content" value="{$contact->adrlocality ?? ''}" placeholder="{$c->__('position.locality')}">
                </div>
            </li>
            <li>
                <span class="primary" aria-hidden="true"></span>
                <div>
                    <div class="select">
                        <label for="country">{$c->__('position.country')}</label>
                        <select name="country">
                            <option value="">{$c->__('position.country')}</option>
                            {loop="$countries"}
                                <option
                                {if="$value == $contact->adrcountry"}
                                    selected
                                {/if}
                                value="{$value}">{$value}</option>
                            {/loop}
                        </select>
                    </div>
                </div>
            </li>
            <li>
                <div>
                    <button
                        onclick="
                            Vcard4_ajaxVcardSubmit(MovimUtils.formToJson('vcard4'));
                            this.value = '{$c->__('button.submitting')}';
                            this.className='button oppose inactive';"
                        class="button color oppose"
                        type="button"
                        id="vcard4validate"
                        >
                        {$c->__('button.save')}
                    </button>
                    <button
                        onclick="document.querySelector('#vcard4form').reset();"
                        type="button"
                        class="button flat oppose">
                        {$c->__('button.reset')}
                    </button>
                </div>
            </li>
        </ul>
    </div>
</form>
{else}
<ul class="list thick">
    <li>
        <span class="primary icon orange bubble color">
            <i class="material-symbols">warning</i>
        </span>
        <div>
            <p>{$c->__('degraded.title')}</p>
            <p class="all">{$c->__('degraded.text_1')}</br>
            {$c->__('degraded.text_2')}</p>
        </div>
    </li>
</ul>
{/if}

<form>
    <div>
        <ul class="list">
            <li>
                <span class="primary icon gray">
                    <i class="material-symbols">inventory</i>
                </span>
                <div>
                    <div class="select">
                        <label for="mam">{$c->__('config.mam_text')}</label>
                        <select name="mam" id="mam" value="{$default}" onchange="Config_ajaxMAMSetConfig(this.value)">
                            <option
                                {if="$default == 'never'"}selected="selected"{/if}
                                value="never">
                                {$c->__('config.mam_never')}
                            </option>
                            <option
                                {if="$default == 'roster'"}selected="selected"{/if}
                                value="roster">
                                {$c->__('page.contacts')}
                            </option>
                            <option
                                {if="$default == 'always'"}selected="selected"{/if}
                                value="always">
                                {$c->__('config.mam_always')}
                            </option>
                        </select>
                    </div>
                </div>
            </li>
        </ul>
    </div>
</form>

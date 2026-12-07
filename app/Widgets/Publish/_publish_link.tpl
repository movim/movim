<section>
    <h3>{$c->__('publish.add_link')}</h3>
    <form name="link" onsubmit="return false;">
        <ul class="list">
            <li>
                <div>
                    <label for="url">URL</label>
                    <input name="url"
                        id="url"
                        type="url"
                        placeholder="http://myurl.com/picture.jpg"/>
                </div>
            </li>
        </ul>
    </form>
</section>
<footer>
    <button onclick="Dialog_ajaxClear();" class="button flat">
        {$c->__('button.close')}
    </button>
    <button onclick="Publish.addUrl(); this.classList.add('disabled');" class="button flat">
        {$c->__('button.add')}
    </button>
</footer>

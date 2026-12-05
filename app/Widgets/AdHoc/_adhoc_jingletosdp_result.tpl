<section class="scroll">
    <form>
        <div>
            <ul class="list">
                <li>
                    <span class="primary icon gray">
                        <i class="material-symbols">code</i>
                    </span>
                    <div>
                        <label for="sdp">{$c->__('tools.sdp_title')}</label>
                        <textarea dir="auto" name="sdp" id="sdp" placeholder="" style="min-height: 60rem;">{$sdp}</textarea>
                    </div>
                </li>
            </ul>
        </div>
    </form>
</section>
<footer>
    <button onclick="AdHoc_ajaxJingleToSDP()" class="button flat">
        {$c->__('button.previous')}
    </button>
    <button onclick="Dialog_ajaxClear()" class="button flat">
        {$c->__('button.close')}
    </button>
</footer>

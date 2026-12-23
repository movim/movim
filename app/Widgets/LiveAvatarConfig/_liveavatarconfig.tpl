<form name="liveavatarconfig">
    <ul class="list card shadow">
        <li class="subheader">
            <div>
                <p>
                    <i class="material-symbols">experiment</i>
                    {$c->__('liveavatarconfig.experiment')}
                </p>
            </div>
        </li>
        <li class="block">
            <ul class="list">
                <li>
                    <span class="primary icon gray sparkles">
                        <i class="material-symbols">sentiment_excited</i>
                    </span>
                    <div>
                        <p>{$c->__('liveavatarconfig.title')}</p>
                        <p>{$c->__('liveavatarconfig.info1')}</p>
                        <p>{$c->__('liveavatarconfig.info2')}</p>
                    </div>
                </li>
                <li>
                    <span class="primary icon gray">
                        <i class="material-symbols">attach_file</i>
                    </span>
                    <div class="drop">
                        <p class="all">
                            {$c->__('liveavatarconfig.pick')}
                        </p>
                        <p class="all">{$c->__('liveavatarconfig.find')} <a href="https://www.opensourceavatars.com/" target="_blank">OpenSourceAvatars</a> or <a href="https://hub.vroid.com/" target="_blank">VRoid Hub</a></p>
                        <br />
                        <input type="file" accept=".vrm,model/gltf-binary" onchange="LiveAvatars.init(this.files[0]); LiveAvatarConfig.enableButton()">
                        <br />
                        <p class="status">
                            <span></span>
                            <button type="button" class="button color oppose disabled" onclick="LiveAvatarConfig.upload();"><i class="material-symbols">upload</i>{$c->__('button.upload')}</button>
                        </span>
                    </div>
                    <div>
                        <section class="stage" id="stage" aria-label="Avatar preview">
                            <canvas id="view"></canvas>
                        </section>
                    </div>
                </li>
            </ul>
        </li>
    </ul>
</form>

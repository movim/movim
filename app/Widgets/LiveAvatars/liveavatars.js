renderer = () => import(
    document.querySelector('script[src*="LiveAvatars_liveavatarsrenderer"]').src
);

var LiveAvatars = {
    toggle: async function () {
        const shown = document.querySelector('#liveavatars').classList.toggle('show');
        const toggle = document.querySelector('#liveavatars_toggle i');
        var parts = MovimUtils.urlParts();

        if (parts.page == 'chat' && parts.params[0]) {
            if (shown) {
                LiveAvatars_ajaxHttpGet(parts.params[0]);
                LiveAvatars_ajaxHttpToggle(parts.params[0], true);
                Chat.scrollTotally();
            } else {
                toggle.classList.remove('fill');
                (await renderer()).clearScene();
                LiveAvatars_ajaxHttpToggle(parts.params[0], false);
            }
        }
    },

    init: async (vrmUrl, vrmUrl2) => (await renderer()).init(vrmUrl, vrmUrl2),
    typing: async (isTyping, who) => (await renderer()).typing(isTyping, who),
    mood: async (choice, who) => (await renderer()).chooseExpression(choice, who),
};
MovimWebsocket.attach(function () {
    LiveAvatarConfig_ajaxGet();
});

var LiveAvatarConfig = {
    enableButton: function () {
        document.querySelector('form[name=liveavatarconfig] button').classList.remove('disabled');
    },
    upload: async function () {
        const file = document.querySelector('form[name=liveavatarconfig] input[type=file]').files[0];
        const button = document.querySelector('form[name=liveavatarconfig] button');
        const percentage = document.querySelector('form[name=liveavatarconfig] .status span');

        if (file?.type == 'model/vrml') {
            const xhr = new XMLHttpRequest();
            const body = new FormData();
            const uuid = crypto.randomUUID();

            body.append(uuid, file, file.name);

            xhr.onreadystatechange = () => {
                if (xhr.readyState === 4) {
                    const json = JSON.parse(xhr.response);

                    if (json) {
                        LiveAvatarConfig_ajaxSet(json.filename);
                    }

                    button.classList.remove('disabled');
                } else {
                    button.classList.add('disabled');
                }
            };

            xhr.upload.onprogress = (e) => { if (e.lengthComputable) percentage.textContent = parseInt((e.loaded / e.total) * 100) + '%'; };

            xhr.open('POST', BASE_URI + 'uploadvrm?id=' + uuid);
            xhr.send(body);
        }
    }
}

var Upload = {
    id: null,
    xhr: null,
    initiated: [],
    attached: [],
    failed: [],
    progressed: [],
    get: null,
    prependName: null,
    name: null,
    uploadName: null,
    file: null,
    canvas: null,
    thumbhash: null,
    uploadButton: null,
    checking: null,

    init: function (appendDate) {
        Upload.launchInitiated();

        if (Upload.file) {
            const dot = Upload.name.lastIndexOf('.');
            let name = dot > 0 ? Upload.name.slice(0, dot) : Upload.name;
            const extension = dot > 0 ? Upload.name.slice(dot + 1) : '';

            if (Upload.prependName) {
                name = Upload.prependName + '_' + name;
            }

            if (name.length > 128) {
                name = name.substring(0, 32) + '_' + MovimUtils.hash(name);
            }

            if (appendDate) {
                // 20261214T160500
                const now = new Date().toISOString().replace(/[-:]/g, '').slice(0, -5);

                name += '_' + now;
            }

            Upload.uploadName = extension ? `${name}.${extension}` : name;

            Upload_ajaxPrepare({
                name: Upload.uploadName,
                size: Upload.file.size,
                type: Upload.file.type
            });
        }
    },

    openFile: function () {
        Upload.clear();
        document.querySelector('input#file').click();
    },

    openImage: function () {
        Upload.clear();
        document.querySelector('input#image').click();
    },

    attach: function (func) {
        if (typeof (func) === "function") {
            this.attached.push(func);
        }
    },

    initiate: function (func) {
        if (typeof (func) === "function") {
            this.initiated.push(func);
        }
    },

    fail: function (func) {
        if (typeof (func) === "function") {
            this.failed.push(func);
        }
    },

    progress: function (func) {
        if (typeof (func) === "function") {
            this.progressed.push(func);
        }
    },

    launchInitiated: function () {
        for (var i = 0; i < Upload.initiated.length; i++) {
            Upload.initiated[i]();
        }
    },

    launchAttached: function () {
        for (var i = 0; i < Upload.attached.length; i++) {
            Upload.attached[i]({
                id: Upload.id,
                thumbhash: Upload.thumbhash ?? null,
                thumbhashWidth: Upload.canvas ? Upload.canvas.width : null,
                thumbhashHeight: Upload.canvas ? Upload.canvas.height : null
            });
        }
    },

    launchFailed: function () {
        for (var i = 0; i < Upload.failed.length; i++) {
            Upload.failed[i]();
        }
    },

    launchProgressed: function (percent) {
        for (var i = 0; i < Upload.progressed.length; i++) {
            Upload.progressed[i](percent);
        }
    },

    preview: function (file) {
        Upload.canvas = null;
        Upload.uploadButton = document.querySelector('#upload_button');

        const resolvedFile = file
            ?? document.getElementById('file')?.files[0]
            ?? document.getElementById('image')?.files[0];
        if (!resolvedFile) return;

        Upload.name = resolvedFile.name;
        Upload.check(resolvedFile);
    },

    thumbhashFrom: function (source, w, h) {
        if (!w || !h) return null;
        const scale = 100 / Math.max(w, h);
        const c = document.createElement('canvas');

        c.width = Math.max(1, Math.round(w * scale));
        c.height = Math.max(1, Math.round(h * scale));

        const ctx = c.getContext('2d');
        ctx.drawImage(source, 0, 0, c.width, c.height);
        const px = ctx.getImageData(0, 0, c.width, c.height);

        return MovimUtils.arrayBufferToBase64(rgbaToThumbHash(px.width, px.height, px.data));
    },

    check: async function (file) {
        const current = Upload.checking = file;

        if (!file.type.startsWith('image/')) {
            Upload.prepare(file);
            return;
        }

        let result;

        try {
            const image = await MovimUtils.loadImage(file);
            result = await Upload.compress(image, file);
        } catch (e) {
            result = { blob: file, canvas: null };
        }

        if (Upload.checking !== current) return;

        Upload.canvas = result.canvas;
        Upload.thumbhash = result.canvas
            ? Upload.thumbhashFrom(result.canvas, result.canvas.width, result.canvas.height)
            : null;

        if (result.blob.type === 'image/jpeg' && file.type !== 'image/jpeg') {
            Upload.name = Upload.name.replace(/\.[^.]*$/, '') + '.jpg';
        }

        Upload.prepare(result.blob);
    },

    compress: async function (image, file) {
        Upload.setCompress(null);
        const resize = file.size > SMALL_PICTURE_LIMIT;

        let width = image.naturalWidth;
        let height = image.naturalHeight;

        if (resize) {
            const ratio = Math.min(1, 1920 / Math.max(width, height));
            width = Math.round(width * ratio);
            height = Math.round(height * ratio);
        }

        const canvas = document.createElement('canvas');
        canvas.width = width;
        canvas.height = height;

        const ctx = canvas.getContext('2d');

        if (resize) {
            ctx.fillStyle = '#fff';
            ctx.fillRect(0, 0, width, height);
        }

        ctx.drawImage(image, 0, 0, width, height);

        if (!resize) return { blob: file, canvas };

        const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.85));

        if (!blob) throw new Error('Canvas encoding failed');

        Upload.setCompress('photo_size_select_small');

        return { blob, canvas };
    },

    prepare: function (file) {
        Upload.file = file;

        const preview = document.querySelector('#upload img.preview_picture');
        const fileInfo = document.querySelector('#upload li.file');

        // If the preview system is there
        if (preview) {
            var toDraw = fileInfo.querySelector('span.primary');
            fileInfo.classList.remove('preview');
            fileInfo.querySelector('p.name').innerText = Upload.name;
            const type = file.type ? file.type + ' · ' : '';
            fileInfo.querySelector('p.desc').innerText = type + MovimUtils.humanFileSize(file.size);

            if (Upload.file.type.startsWith('image/')) {
                const url = URL.createObjectURL(Upload.file);
                preview.src = url;

                preview.addEventListener('error', () => URL.revokeObjectURL(url), { once: true });
                toDraw.onclick = () => {
                    Draw.initCanvas = Upload.canvas ?? preview;
                    Draw_ajaxHttpGet();

                    Dialog_ajaxClear();
                    Upload.abort();
                };

                fileInfo.classList.add('preview');
            } else {
                preview.removeAttribute('src');
            }
        }

        if (Upload.uploadButton) {
            if (!document.querySelector('#upload p.limit') || document.querySelector('#upload p.limit').dataset.limit >= file.size) {
                Upload.uploadButton.classList.remove('disabled');
            } else {
                Upload.uploadButton.classList.add('disabled');
            }
        }
    },

    request: function (route, id) {
        if (!Upload.file) return;

        Upload.xhr = new XMLHttpRequest();
        Upload.id = id;

        if (Upload.uploadButton) {
            Upload.uploadButton.classList.add('disabled');
        }

        Upload.xhr.upload.addEventListener('progress', function (evt) {
            if (!evt.lengthComputable) return;
            const percent = Math.floor(evt.loaded / evt.total * 100);

            Upload.launchProgressed(percent);
            Upload.setProgress('arrow_upload_progress', percent == 100 ? '' : percent + '%');
        });

        const fail = () => {
            Upload.launchFailed();
            Upload_ajaxFailed();
            Upload.setProgress('error', '');
            Upload.uploadButton?.classList.remove('disabled');
        };

        Upload.xhr.addEventListener('load', () => {
            if (Upload.xhr.status >= 200 && Upload.xhr.status < 400) {
                Dialog.clear();
                Upload.launchAttached();
                Upload.clear();
                Upload.uploadButton?.classList.remove('disabled');
            } else {
                fail();
            }
        });
        Upload.xhr.addEventListener('error', fail);

        Upload.xhr.open("POST", route, true);

        const formData = new FormData();
        formData.append(Upload.id, Upload.file, Upload.uploadName ?? Upload.name);
        Upload.xhr.send(formData);

        Upload.setProgress('arrow_upload_ready', '');
    },

    setCompress: function (icon) {
        if (document.querySelector('#upload_progress')) {
            document.querySelector('#upload_progress span.primary.compress i').innerText = icon;
        }
    },

    setProgress: function (icon, text) {
        if (document.querySelector('#upload_progress')) {
            document.querySelector('#upload_progress span.primary.upload i').innerText = icon;
            document.querySelector('#upload_progress li p').innerText = text;
        }
    },

    abort: function () {
        if (Upload.xhr) Upload.xhr.abort();
        Upload.clear();
    },

    clear: function () {
        if (document.getElementById('file')) {
            document.getElementById('file').value = null;
        }

        if (document.getElementById('image')) {
            document.getElementById('image').value = null;
        }

        Upload.checking = null;
        Upload.name = null;
        Upload.uploadName = null;
        Upload.prependName = null;
        Upload.file = null;
        Upload.thumbhash = null;
        Upload.canvas = null;
    },

    attachEvents: function () {
        if (Upload.file) Upload.preview(Upload.file);

        const upload = document.querySelector('#upload');
        if (typeof Chat != 'undefined' && Chat.isEncrypted()) upload.classList.add('encrypted');

        const dropArea = upload.querySelector('div.drop');

        dropArea.addEventListener('dragover', ev => {
            ev.preventDefault();
            dropArea.classList.add('dropped');
        });
        dropArea.addEventListener('dragleave', ev => {
            if (ev.relatedTarget && dropArea.contains(ev.relatedTarget)) return;
            dropArea.classList.remove('dropped');
        });
        dropArea.addEventListener('drop', ev => {
            ev.preventDefault();
            dropArea.classList.remove('dropped');
            const [file] = ev.dataTransfer.files;
            if (file) Upload.preview(file);
        });
    },

    dragHasFiles: function (ev) {
        return ev.dataTransfer?.types?.includes('Files') ?? false;
    },

    receive: function (file) {
        if (!file || document.getElementById('upload')) return;
        Upload.file = file;
        Upload.name = file.name;
        Upload_ajaxGetPanel();
    },
}

/**
 * Handle the paste event
 */

MovimEvents.registerWindow('paste', 'upload', (e) => {
    Upload.receive(e.clipboardData?.files?.[0]);
});

/**
 * Handle the global drop event
 */

MovimEvents.registerBody('dragover', 'upload', (ev) => {
    if (document.getElementById('upload') || !Upload.dragHasFiles(ev)) return;

    ev.preventDefault();
    document.body.classList.add('dropped');
});

MovimEvents.registerBody('drop', 'upload', (ev) => {
    if (document.getElementById('upload') || !Upload.dragHasFiles(ev)) return;

    ev.preventDefault();
    document.body.classList.remove('dropped');

    Upload.receive(ev.dataTransfer.files[0]);
});

MovimEvents.registerBody('dragleave', 'upload', (ev) => {
    if (ev.relatedTarget && document.body.contains(ev.relatedTarget)) return;
    document.body.classList.remove('dropped');
});

/**
 * uploader.js
 *
 * HHK's file upload dialog: Uppy (window.Uppy, from the vendor bundle) in a
 * modal Dashboard that posts one file, as multipart form data, to an HHK web
 * service. Used by the guest photo (house/js/guestload.js, admin/js/nameEd.js)
 * and document upload (house/js/documentUpload.js) dialogs.
 *
 * openUploader() builds a new dialog each time and destroys it when it
 * closes, which also turns off the webcam.
 */

/**
 * @param {Object}   opts
 * @param {string}   opts.endpoint          web service URL, e.g. '../house/ws_resc.php'
 * @param {string}   opts.fieldName         the file's form field name, e.g. 'guestPhoto'
 * @param {Object}   opts.meta              other form fields posted with the file, e.g. { cmd: 'putguestphoto', guestId: 12 }
 * @param {string[]} opts.allowedFileTypes  MIME types the picker accepts
 * @param {number}   [opts.maxFileSize]     bytes; default 5 MB
 * @param {number}   [opts.maxImageSize]    images are scaled down to fit this many pixels square before upload
 * @param {Object}   [opts.crop]            Cropper.js options for the image editor, e.g. { aspectRatio: 1 }; omit for no editor
 * @param {boolean}  [opts.cropFirst]       open the image editor as soon as an image is added
 * @param {boolean}  [opts.webcam]          offer taking a picture with the camera
 * @param {Array}    [opts.metaFields]      extra fields the user fills in for the file (Uppy Dashboard metaFields); posted too
 * @param {Function} [opts.onFileAdded]     (uppy, file) when a file is picked, e.g. to fill in metaFields defaults
 * @param {Function} [opts.beforeUpload]    (uppy, file) just before it is posted, after scaling and cropping
 * @param {string}   [opts.note]            help text under the drop area
 * @param {Function} opts.onSuccess         (responseBody, file) after the service saved the file
 * @returns {Uppy.Uppy}
 */
function openUploader(opts) {
    'use strict';

    const { Uppy, Dashboard, Webcam, ImageEditor, Compressor, XHRUpload } = window.Uppy;
    const metaFieldIds = (opts.metaFields || []).map(field => field.id);

    const uppy = new Uppy({
        allowMultipleUploadBatches: false,
        restrictions: {
            maxNumberOfFiles: 1,
            maxFileSize: opts.maxFileSize || 5000000,
            allowedFileTypes: opts.allowedFileTypes
        },
        meta: opts.meta
    });

    uppy.use(Dashboard, {
        inline: false,
        closeAfterFinish: true,
        closeModalOnClickOutside: true,
        proudlyDisplayPoweredByUppy: false,
        theme: 'light',
        note: opts.note || null,
        metaFields: opts.metaFields || [],
        autoOpen: opts.cropFirst ? 'imageEditor' : (opts.metaFields ? 'metaEditor' : null)
    });

    if (opts.webcam) {
        uppy.use(Webcam, { modes: ['picture'], mirror: true, showVideoSourceDropdown: true });
    }

    if (opts.crop) {
        uppy.use(ImageEditor, {
            quality: 0.9,
            cropperOptions: Object.assign({ viewMode: 1, autoCropArea: 1 }, opts.crop),
            actions: {
                cropSquare: !opts.crop.aspectRatio,
                cropWidescreen: !opts.crop.aspectRatio,
                cropWidescreenVertical: !opts.crop.aspectRatio
            }
        });
    }

    if (opts.maxImageSize) {
        // Scale images down, keeping their type (no PNG to JPEG conversion).
        uppy.use(Compressor, {
            maxWidth: opts.maxImageSize,
            maxHeight: opts.maxImageSize,
            quality: 0.9,
            convertSize: Infinity
        });
    }

    uppy.use(XHRUpload, {
        endpoint: opts.endpoint,
        fieldName: opts.fieldName,
        formData: true,
        allowedMetaFields: Object.keys(opts.meta || {}).concat(metaFieldIds),
        // HHK services answer 200 with {"error": "..."} when they refuse a file.
        getResponseData: function (xhr) {
            let body;
            try {
                body = JSON.parse(xhr.responseText);
            } catch (e) {
                throw new Error('The server sent an unexpected response.');
            }
            if (body && body.error) {
                throw new Error(body.error);
            }
            return body;
        }
    });

    if (opts.onFileAdded) {
        uppy.on('file-added', file => opts.onFileAdded(uppy, file));
    }

    if (opts.beforeUpload) {
        // Added after the Compressor's, so it runs after it.
        uppy.addPreProcessor(fileIDs => {
            fileIDs.forEach(id => opts.beforeUpload(uppy, uppy.getFile(id)));
        });
    }

    uppy.on('upload-success', (file, response) => opts.onSuccess(response.body, file));

    uppy.on('upload-error', (file, error) => {
        uppy.info(error.message, 'error', 8000);
    });

    // Let the Dashboard finish closing first.
    uppy.on('dashboard:modal-closed', () => setTimeout(() => uppy.destroy(), 0));

    uppy.getPlugin('Dashboard').openModal();

    return uppy;
}

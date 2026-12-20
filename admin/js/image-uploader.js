/**
 * Image Uploader Component
 * Handles drag-drop file uploads, preview, reordering, and image management
 */
class ImageUploader {
    constructor(options = {}) {
        this.dropZoneSelector = options.dropZoneSelector || '.image-upload-zone';
        this.gallerySelector = options.gallerySelector || '.image-gallery';
        this.slabSlugInput = options.slabSlugInput || '#slabSlug';
        this.mainImageInput = options.mainImageInput || '#mainImage';
        this.images = [];
        this.uploadInProgress = false;

        this.init();
    }

    init() {
        this.dropZone = document.querySelector(this.dropZoneSelector);
        this.gallery = document.querySelector(this.gallerySelector);
        this.slabSlugField = document.querySelector(this.slabSlugInput);
        this.mainImageField = document.querySelector(this.mainImageInput);

        if (!this.dropZone || !this.gallery) {
            console.error('ImageUploader: Required elements not found');
            return;
        }

        this.setupDropZone();
        this.setupGalleryEvents();
    }

    setupDropZone() {
        // Drag over effect
        this.dropZone.addEventListener('dragover', (e) => {
            e.preventDefault();
            e.stopPropagation();
            this.dropZone.classList.add('drag-over');
        });

        this.dropZone.addEventListener('dragleave', (e) => {
            e.preventDefault();
            e.stopPropagation();
            this.dropZone.classList.remove('drag-over');
        });

        // Drop handler
        this.dropZone.addEventListener('drop', (e) => {
            e.preventDefault();
            e.stopPropagation();
            this.dropZone.classList.remove('drag-over');
            this.handleFiles(e.dataTransfer.files);
        });

        // Click to select files
        const fileInput = this.dropZone.querySelector('input[type="file"]');
        if (fileInput) {
            fileInput.addEventListener('change', (e) => {
                this.handleFiles(e.target.files);
            });
        }

        // Make whole zone clickable
        this.dropZone.addEventListener('click', (e) => {
            if (e.target === this.dropZone || e.target.closest('.drop-text')) {
                const fileInput = this.dropZone.querySelector('input[type="file"]');
                if (fileInput) fileInput.click();
            }
        });
    }

    setupGalleryEvents() {
        // Event delegation for gallery controls
        this.gallery.addEventListener('click', (e) => {
            const deleteBtn = e.target.closest('.delete-image-btn');
            const setMainBtn = e.target.closest('.set-main-btn');

            if (deleteBtn) {
                const imageId = deleteBtn.dataset.imageId;
                const imagePath = deleteBtn.dataset.imagePath;
                console.log('Delete button clicked - imageId:', imageId, 'imagePath:', imagePath);
                console.log('Delete button element:', deleteBtn);
                console.log('Button attributes:', {
                    'data-image-id': deleteBtn.getAttribute('data-image-id'),
                    'data-image-path': deleteBtn.getAttribute('data-image-path')
                });
                this.deleteImage(imageId, imagePath);
            }

            if (setMainBtn) {
                const imagePath = setMainBtn.dataset.imagePath;
                this.setMainImage(imagePath);
            }
        });

        // Setup drag-to-reorder
        this.setupDragReorder();
    }

    setupDragReorder() {
        let draggedElement = null;

        this.gallery.addEventListener('dragstart', (e) => {
            if (e.target.classList.contains('image-item')) {
                draggedElement = e.target;
                e.target.classList.add('dragging');
                e.dataTransfer.effectAllowed = 'move';
            }
        });

        this.gallery.addEventListener('dragend', (e) => {
            document.querySelectorAll('.image-item').forEach(item => {
                item.classList.remove('dragging', 'drag-over');
            });
            draggedElement = null;
        });

        this.gallery.addEventListener('dragover', (e) => {
            e.preventDefault();
            e.dataTransfer.dropEffect = 'move';
            const imageItem = e.target.closest('.image-item');
            if (imageItem && draggedElement && imageItem !== draggedElement) {
                imageItem.classList.add('drag-over');
            }
        });

        this.gallery.addEventListener('dragleave', (e) => {
            const imageItem = e.target.closest('.image-item');
            if (imageItem) {
                imageItem.classList.remove('drag-over');
            }
        });

        this.gallery.addEventListener('drop', (e) => {
            e.preventDefault();
            const imageItem = e.target.closest('.image-item');
            if (imageItem && draggedElement && imageItem !== draggedElement) {
                // Swap positions
                imageItem.parentNode.insertBefore(draggedElement, imageItem);
                this.updateImageOrder();
            }
        });
    }

    handleFiles(files) {
        if (this.uploadInProgress) {
            alert('Please wait for current uploads to complete');
            return;
        }

        const fileArray = Array.from(files);
        if (fileArray.length === 0) return;

        // Process files sequentially
        this.uploadFiles(fileArray, 0);
    }

    async uploadFiles(fileArray, index) {
        if (index >= fileArray.length) {
            console.log('All files uploaded');
            return;
        }

        const file = fileArray[index];
        this.uploadInProgress = true;

        try {
            await this.uploadFile(file);
            // Upload next file
            this.uploadFiles(fileArray, index + 1);
        } catch (error) {
            console.error('Upload error:', error);
            alert('Error uploading ' + file.name + ': ' + error.message);
            this.uploadInProgress = false;
        }
    }

    async uploadFile(file) {
        console.log('Starting upload for:', file.name, 'Size:', file.size, 'Type:', file.type);

        // Validate file type on client side
        const validTypes = ['image/jpeg', 'image/png', 'image/webp', 'video/mp4', 'video/quicktime'];
        if (!validTypes.includes(file.type)) {
            throw new Error('Invalid file type. Allowed: JPG, PNG, WebP, MP4, MOV');
        }

        // Get slab slug
        const slabSlug = this.slabSlugField ? this.slabSlugField.value : '';
        console.log('Slab slug:', slabSlug);
        if (!slabSlug) {
            throw new Error('Please enter a slab name first');
        }

        // Create form data
        const formData = new FormData();
        formData.append('file', file);
        formData.append('slab_slug', slabSlug);
        console.log('Form data prepared, sending to /admin/api/upload-image.php');

        // Show upload progress
        const progressId = 'progress-' + Date.now();
        const progressHTML = `
            <div id="${progressId}" class="upload-progress">
                <div class="progress-text">${file.name}</div>
                <div class="progress-bar">
                    <div class="progress-fill" style="width: 0%"></div>
                </div>
            </div>
        `;
        this.gallery.insertAdjacentHTML('beforeend', progressHTML);
        const progressElement = document.getElementById(progressId);

        return new Promise((resolve, reject) => {
            const xhr = new XMLHttpRequest();

            // Track upload progress
            xhr.upload.addEventListener('progress', (e) => {
                if (e.lengthComputable) {
                    const progress = (e.loaded / e.total) * 100;
                    const fill = progressElement.querySelector('.progress-fill');
                    if (fill) fill.style.width = progress + '%';
                }
            });

            xhr.addEventListener('load', () => {
                progressElement.remove();

                console.log('Server response status:', xhr.status);
                console.log('Server response text:', xhr.responseText);

                try {
                    const response = JSON.parse(xhr.responseText);
                    console.log('Parsed response:', response);

                    if (response.success) {
                        console.log('Upload successful, adding to gallery');

                        const uploadedType =
                            file.type && file.type.startsWith('video/')
                                ? 'video'
                                : 'image';

                        this.addImageToGallery(
                            response.path,
                            response.thumb_path,
                            response.id,
                            uploadedType
                        );

                        this.uploadInProgress = false;
                        resolve();
                    }
                    else {
                        console.error('Server returned error:', response.error);
                        reject(new Error(response.error || 'Upload failed'));
                    }
                } catch (e) {
                    console.error('Failed to parse response:', e);
                    reject(new Error('Invalid server response: ' + xhr.responseText));
                }
            });

            xhr.addEventListener('error', () => {
                progressElement.remove();
                reject(new Error('Network error'));
            });

            xhr.addEventListener('abort', () => {
                progressElement.remove();
                reject(new Error('Upload cancelled'));
            });

            xhr.open('POST', '/admin/api/upload-image.php', true);
            xhr.send(formData);
        });
    }

    addImageToGallery(imagePath, thumbPath, imageId = null, mediaType = null) {
        const uniqueId = 'img-' + Date.now();
        const ext = imagePath.split('.').pop().toLowerCase();

        const isVideo =
        mediaType === 'video' ||
        ['mp4', 'mov', 'webm', 'm4v'].includes(ext);

        console.log('===== ADDING MEDIA TO GALLERY =====');
        console.log('Path:', imagePath);
        console.log('ID:', imageId);
        console.log('Media Type:', mediaType);
        console.log('Is Video:', isVideo);
        console.log('Gallery before:', this.gallery.children.length);

        //const isVideo = ['mp4', 'mov'].includes(ext);

        // Ensure paths are absolute (start with /)
        //const absolutePath = imagePath.startsWith('/') ? imagePath : '/' + imagePath;
        //const absoluteThumbPath = thumbPath.startsWith('/') ? thumbPath : '/' + thumbPath;

        let absolutePath = imagePath;
        let absoluteThumbPath = thumbPath;

        // If it's already a complete URL, keep it exactly as it is.
        // Otherwise convert the relative path to an absolute path.
        if (!/^https?:\/\//i.test(absolutePath)) {
            absolutePath = absolutePath.startsWith('/')
                ? absolutePath
                : '/' + absolutePath;
        }

        if (!/^https?:\/\//i.test(absoluteThumbPath)) {
            absoluteThumbPath = absoluteThumbPath.startsWith('/')
                ? absoluteThumbPath
                : '/' + absoluteThumbPath;
        }

        const imageHTML = `
            <div
                class="image-item"
                draggable="true"
                data-path="${absolutePath}"
                data-type="${isVideo ? 'video' : 'image'}"
            >
                <div class="image-preview">

                    ${isVideo ?
                        `<video
                            src="${absoluteThumbPath}"
                            controls
                        ></video>` :
                        `<img
                            src="${absoluteThumbPath}"
                            alt="Upload preview"
                        >`
                    }

                    <div class="image-overlay">

                        ${
                            isVideo
                                ? ''
                                : `<button
                                    type="button"
                                    class="set-main-btn"
                                    data-image-path="${absolutePath}"
                                    title="Set as main image"
                                >
                                    ⭐
                                </button>`
                        }

                        <button
                            type="button"
                            class="delete-image-btn"
                            data-image-id="${imageId || ''}"
                            data-image-path="${absolutePath}"
                            title="Delete media"
                        >
                            ✕
                        </button>

                    </div>
                </div>

                <div class="image-info">
                    <small>${imagePath.split('/').pop()}</small>
                </div>
            </div>
        `;

        this.gallery.insertAdjacentHTML('beforeend', imageHTML);

        console.log('===== PREVIEW INSERTED =====');
        console.log('Gallery children after insert:', this.gallery.children.length);
        console.log('Inserted path:', absolutePath);
        console.log('Inserted thumb:', absoluteThumbPath);
        console.log('Inserted type:', isVideo ? 'video' : 'image');
        console.log('Last gallery item:', this.gallery.lastElementChild);

        // Store image data with absolute paths
        this.images.push({
            id: imageId ? parseInt(imageId, 10) : 0,
            path: absolutePath,
            thumb: absoluteThumbPath,
            isVideo: isVideo
        });

        // Update main image field if first image
        // if (this.images.length === 1 && this.mainImageField) {
        //     this.mainImageField.value = absolutePath;
        // }

        // Set first IMAGE as main image.
        // Never set a video as the WooCommerce main image.
        if (
            !isVideo &&
            this.mainImageField &&
            !this.mainImageField.value
        ) {
            this.mainImageField.value =
                absolutePath;
        }
    }

    setMainImage(imagePath) {
        // Update main image field
        if (this.mainImageField) {
            this.mainImageField.value = imagePath;
        }

        // Update UI - show star on main image
        this.gallery.querySelectorAll('.set-main-btn').forEach(btn => {
            if (btn.dataset.imagePath === imagePath) {
                btn.classList.add('is-main');
            } else {
                btn.classList.remove('is-main');
            }
        });

        console.log('Main image set to:', imagePath);
    }

    deleteImage(imageId, imagePath) {

        console.log(
            'Delete triggered - imageId:',
            imageId,
            'imagePath:',
            imagePath
        );

        if (!confirm('Are you sure you want to remove this image from the product?')) {
            return;
        }

        /*
         * ---------------------------------------------------------
         * 1. Remove image from the DOM
         * ---------------------------------------------------------
         */

        const imageItem = this.gallery.querySelector(
            `[data-path="${CSS.escape(imagePath)}"]`
        );

        if (imageItem) {
            imageItem.remove();
            console.log('Image removed from gallery DOM');
        }


        /*
         * ---------------------------------------------------------
         * 2. Remove image from JavaScript images array
         * ---------------------------------------------------------
         */

        this.images = this.images.filter(
            img => img.path !== imagePath
        );

        console.log(
            'Remaining images:',
            this.images
        );


        /*
         * ---------------------------------------------------------
         * 3. Update main image if necessary
         * ---------------------------------------------------------
         */

        if (
            this.mainImageField &&
            this.mainImageField.value === imagePath
        ) {

            if (this.images.length > 0) {

                this.mainImageField.value =
                    this.images[0].path;

            } else {

                this.mainImageField.value = '';

            }
        }


        /*
         * ---------------------------------------------------------
         * 4. IMPORTANT:
         *    Update gallery hidden field
         * ---------------------------------------------------------
         */

        this.updateGalleryHiddenField();


        console.log(
            'Gallery after delete:',
            this.images
        );

        console.log(
            'galleryImages hidden value:',
            document.getElementById('galleryImages')?.value
        );

        alert('Image removed from product gallery.');
    }

    // async updateImageOrder() {
    //     const imageItems = this.gallery.querySelectorAll('.image-item');
    //     const imageOrder = [];

    //     imageItems.forEach((item, index) => {
    //         const imagePath = item.dataset.path;
    //         imageOrder.push({
    //             path: imagePath,
    //             order: index
    //         });
    //     });

    //     try {
    //         const formData = new FormData();
    //         formData.append('image_order', JSON.stringify(imageOrder));

    //         const response = await fetch('/api/reorder-images.php', {
    //             method: 'POST',
    //             body: formData
    //         });

    //         const data = await response.json();

    //         if (data.success) {
    //             console.log('Images reordered');
    //         } else {
    //             console.error('Reorder error:', data.error);
    //         }
    //     } catch (error) {
    //         console.error('Reorder error:', error);
    //     }
    // }

    async updateImageOrder() {

        // The order is already maintained by the DOM.
        // It will be collected by getGalleryData()
        // when the product is saved.

        const galleryData = this.getGalleryData();

        console.log(
            'Gallery order updated locally:',
            galleryData
        );

        return galleryData;
    }

    /* new code */
    /**
     * Get current gallery data
     *
     * Returns all gallery images in their current order.
     */
    // getGalleryData() {

    //     const imageItems = this.gallery.querySelectorAll('.image-item');

    //     const gallery = [];

    //     imageItems.forEach((item, index) => {

    //         const deleteButton =
    //             item.querySelector('.delete-image-btn');

    //         const imageId =
    //             deleteButton ? deleteButton.dataset.imageId : '';

    //         const imagePath =
    //             item.dataset.path || '';

    //         gallery.push({
    //             id: imageId ? parseInt(imageId, 10) : 0,
    //             path: imagePath,
    //             order: index,
    //             type: item.dataset.type || 'image'
    //         });

    //     });

    //     return gallery;
    // }


    getGalleryData() {

        const imageItems = this.gallery.querySelectorAll('.image-item');

        const gallery = [];

        imageItems.forEach((item, index) => {

            const deleteButton =
                item.querySelector('.delete-image-btn');

            const imageId =
                deleteButton
                    ? deleteButton.dataset.imageId
                    : '';

            const imagePath =
                item.dataset.path || '';

            const mediaType =
                item.dataset.type || 'image';


            gallery.push({

                id:
                    imageId
                        ? parseInt(imageId, 10)
                        : 0,

                path:
                    imagePath,

                order:
                    index,

                type:
                    mediaType

            });

        });

        return gallery;
    }

    /**
     * Get uploaded images as array of paths
     * Used when submitting the form
     */
    getUploadedImages() {
        return this.images.map(img => img.path);
    }

    /**
     * Get main image path
     */
    getMainImage() {
        return this.mainImageField ? this.mainImageField.value : '';
    }

    /**
     * Load existing images (for edit page)
     */
    // loadExistingImages(images) {
    //     images.forEach(imageData => {
    //         this.addImageToGallery(imageData.path, imageData.thumb_path || imageData.path, imageData.id);
    //     });
    // }

    /**
     * Load existing gallery media (images + videos)
     */
    loadExistingImages(images) {

        images.forEach(imageData => {

            this.addImageToGallery(
                imageData.path,
                imageData.thumb_path || imageData.path,
                imageData.id,
                imageData.type || 'image'
            );

        });
    }


}

// Export for use in HTML
window.ImageUploader = ImageUploader;

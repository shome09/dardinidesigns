
document.addEventListener('DOMContentLoaded', function () {

    /* =========================================================
       ADD CATEGORY
    ========================================================= */

    const addForm = document.getElementById('crp-add-category-form');

    if (addForm) {
        addForm.addEventListener('submit', async function (event) {
            event.preventDefault();

            const button = addForm.querySelector('button[type="submit"]');
            const originalText = button.textContent;

            button.disabled = true;
            button.textContent = 'Adding...';

            const formData = new FormData(addForm);
            formData.append('action', 'add_category');

            try {
                const response = await fetch(window.location.href, {
                    method: 'POST',
                    body: formData
                });

                const data = await response.json();

                if (!data.success) {
                    alert(data.message || 'Unable to create category.');
                    return;
                }

                alert(data.message || 'Category created successfully.');
                window.location.reload();

            } catch (error) {
                console.error('Add category error:', error);
                alert('Something went wrong while creating the category.');

            } finally {
                button.disabled = false;
                button.textContent = originalText;
            }
        });
    }


    /* =========================================================
       EDIT CATEGORY - OPEN MODAL
    ========================================================= */

    const editModal = document.getElementById('crp-edit-category-modal');
    const editForm = document.getElementById('crp-edit-category-form');
    const editParentSelect = document.getElementById('edit_category_parent');

    function resetParentOptions() {
        if (!editParentSelect) return;

        Array.from(editParentSelect.options).forEach(function (option) {
            option.disabled = false;
        });
    }

    function closeEditModal() {
        if (editModal) {
            editModal.style.display = 'none';
        }

        resetParentOptions();
    }

    document.addEventListener('click', function (event) {

        const button = event.target.closest('.crp-edit-category');

        if (!button) return;

        const categoryId = button.dataset.categoryId || '';
        const categoryName = button.dataset.categoryName || '';
        const categoryDescription = button.dataset.categoryDescription || '';
        const categoryParent = button.dataset.categoryParent || '0';

        const descendantIds = (button.dataset.categoryDescendants || '')
            .split(',')
            .map(id => id.trim())
            .filter(Boolean);

        const idField = document.getElementById('edit_category_id');
        const nameField = document.getElementById('edit_category_name');
        const descriptionField = document.getElementById('edit_category_description');

        if (idField) idField.value = categoryId;
        if (nameField) nameField.value = categoryName;
        if (descriptionField) descriptionField.value = categoryDescription;

        /*
         * Parent dropdown:
         * Disable the current category and all its descendants.
         * This prevents circular category relationships.
         */

        if (editParentSelect) {

            resetParentOptions();

            Array.from(editParentSelect.options).forEach(function (option) {

                if (
                    option.value === categoryId ||
                    descendantIds.includes(option.value)
                ) {
                    option.disabled = true;
                }

            });

            editParentSelect.value = categoryParent;
        }

        if (editModal) {
            editModal.style.display = 'block';
        }

    });


    /* =========================================================
       EDIT CATEGORY - CLOSE MODAL
    ========================================================= */

    document.addEventListener('click', function (event) {

        if (event.target.id === 'crp-cancel-edit-category') {
            closeEditModal();
        }

        if (
            event.target.classList.contains('crp-category-overlay') &&
            editModal &&
            editModal.contains(event.target)
        ) {
            closeEditModal();
        }

    });


    /* =========================================================
       EDIT CATEGORY - SAVE
    ========================================================= */

    if (editForm) {

        editForm.addEventListener('submit', async function (event) {

            event.preventDefault();

            const button = document.getElementById('crp-save-category');

            if (!button) return;

            const originalText = button.textContent;

            button.disabled = true;
            button.textContent = 'Saving...';

            const formData = new FormData(editForm);
            formData.append('action', 'update_category');

            try {

                const response = await fetch(window.location.href, {
                    method: 'POST',
                    body: formData
                });

                const data = await response.json();

                if (!data.success) {
                    alert(data.message || 'Unable to update category.');
                    return;
                }

                alert(data.message || 'Category updated successfully.');

                window.location.reload();

            } catch (error) {

                console.error('Update category error:', error);

                alert('Something went wrong while updating the category.');

            } finally {

                button.disabled = false;
                button.textContent = originalText;

            }

        });

    }


    /* =========================================================
       DELETE CATEGORY - OPEN MODAL
    ========================================================= */

    const deleteModal = document.getElementById('crp-delete-category-modal');

    document.addEventListener('click', function (event) {

        const button = event.target.closest('.crp-delete-category');

        if (!button) return;

        const categoryId = button.dataset.categoryId || '';
        const categoryName = button.dataset.categoryName || '';

        const categoryItem = button.closest('.category-item');

        /*
         * Prevent deletion when the category has products.
         */

        if (categoryItem) {

            const productText = categoryItem.querySelector('.category-meta');

            if (productText) {

                const match = productText.textContent.match(/Products:\s*(\d+)/i);

                if (match && parseInt(match[1], 10) > 0) {

                    alert(
                        'This category contains products and cannot be deleted. Please remove the products from this category first.'
                    );

                    return;
                }
            }
        }

        const idField = document.getElementById('delete_category_id');
        const nameField = document.getElementById('crp-delete-category-name');

        if (idField) idField.value = categoryId;
        if (nameField) nameField.textContent = categoryName;

        if (deleteModal) {
            deleteModal.style.display = 'block';
        }

    });


    /* =========================================================
       DELETE CATEGORY - CLOSE MODAL
    ========================================================= */

    document.addEventListener('click', function (event) {

        if (event.target.id === 'crp-cancel-delete-category') {

            if (deleteModal) {
                deleteModal.style.display = 'none';
            }

        }

        if (
            event.target.classList.contains('crp-category-overlay') &&
            deleteModal &&
            deleteModal.contains(event.target)
        ) {

            deleteModal.style.display = 'none';

        }

    });


    /* =========================================================
       DELETE CATEGORY - CONFIRM
    ========================================================= */

    const confirmDeleteButton = document.getElementById(
        'crp-confirm-delete-category'
    );

    if (confirmDeleteButton) {

        confirmDeleteButton.addEventListener('click', async function () {

            const categoryId = document.getElementById(
                'delete_category_id'
            ).value;

            if (!categoryId) {
                alert('Invalid category.');
                return;
            }

            const originalText = confirmDeleteButton.textContent;

            confirmDeleteButton.disabled = true;
            confirmDeleteButton.textContent = 'Deleting...';

            const formData = new FormData();

            formData.append('action', 'delete_category');
            formData.append('category_id', categoryId);

            try {

                const response = await fetch(window.location.href, {
                    method: 'POST',
                    body: formData
                });

                const data = await response.json();

                if (!data.success) {
                    alert(data.message || 'Unable to delete category.');
                    return;
                }

                alert(data.message || 'Category deleted successfully.');

                window.location.reload();

            } catch (error) {

                console.error('Delete category error:', error);

                alert('Something went wrong while deleting the category.');

            } finally {

                confirmDeleteButton.disabled = false;
                confirmDeleteButton.textContent = originalText;

            }

        });

    }

});

document.addEventListener("DOMContentLoaded", function () {

    const tbody = document.getElementById("productTableBody");

    if (!tbody) return;

    let draggedRow = null;

    // Make rows draggable
    tbody.querySelectorAll(".sortable-product-row").forEach(row => {

        row.draggable = true;

        row.addEventListener("dragstart", function () {

            draggedRow = this;
            this.classList.add("dragging");

        });

        row.addEventListener("dragend", function () {

            this.classList.remove("dragging");
            draggedRow = null;

        });

    });

    tbody.addEventListener("dragover", function (e) {

        e.preventDefault();

        const afterElement = getDragAfterElement(tbody, e.clientY);

        if (!draggedRow) return;

        if (afterElement == null) {

            tbody.appendChild(draggedRow);

        } else {

            tbody.insertBefore(draggedRow, afterElement);

        }

    });

    function getDragAfterElement(container, y) {

        const elements = [...container.querySelectorAll(".sortable-product-row:not(.dragging)")];

        return elements.reduce((closest, child) => {

            const box = child.getBoundingClientRect();

            const offset = y - box.top - box.height / 2;

            if (offset < 0 && offset > closest.offset) {

                return {
                    offset: offset,
                    element: child
                };

            } else {

                return closest;

            }

        }, {
            offset: Number.NEGATIVE_INFINITY
        }).element;

    }

});

/*
|--------------------------------------------------------------------------
| SAVE PRODUCT ORDER
|--------------------------------------------------------------------------
*/

document.addEventListener(
    "DOMContentLoaded",
    function () {

        const tbody =
            document.getElementById(
                "productTableBody"
            );

        const saveButton =
            document.getElementById(
                "saveProductOrder"
            );

        const message =
            document.getElementById(
                "productOrderMessage"
            );


        if (!tbody || !saveButton) {
            return;
        }


        saveButton.addEventListener(
            "click",
            async function () {

                /*
                |--------------------------------------------------------------------------
                | GET CURRENT ROW ORDER
                |--------------------------------------------------------------------------
                */

                const rows =
                    tbody.querySelectorAll(
                        ".sortable-product-row"
                    );


                const productOrder =
                    Array.from(rows).map(
                        function (row) {

                            return row.dataset.productId;

                        }
                    );


                if (!productOrder.length) {

                    return;

                }


                /*
                |--------------------------------------------------------------------------
                | DISABLE BUTTON
                |--------------------------------------------------------------------------
                */

                const originalText =
                    saveButton.textContent;


                saveButton.disabled = true;

                saveButton.textContent =
                    "Saving...";


                /*
                |--------------------------------------------------------------------------
                | SEND ORDER
                |--------------------------------------------------------------------------
                */

                const formData =
                    new FormData();


                formData.append(
                    "action",
                    "save_product_order"
                );


                formData.append(
                    "product_order",
                    JSON.stringify(productOrder)
                );


                try {

                    const response =
                        await fetch(
                            window.location.href,
                            {
                                method: "POST",
                                body: formData
                            }
                        );


                    const data =
                        await response.json();


                    if (!data.success) {

                        alert(
                            data.message ||
                            "Unable to save product order."
                        );

                        return;

                    }


                    /*
                    |--------------------------------------------------------------------------
                    | SUCCESS MESSAGE
                    |--------------------------------------------------------------------------
                    */

                    if (message) {

                        message.textContent =
                            data.message ||
                            "Product order saved successfully.";

                        message.style.display =
                            "inline-block";

                    }


                } catch (error) {

                    console.error(
                        "Product order error:",
                        error
                    );


                    alert(
                        "Something went wrong while saving the product order."
                    );


                } finally {

                    saveButton.disabled = false;

                    saveButton.textContent =
                        originalText;

                }

            }
        );

    }
);
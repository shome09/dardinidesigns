/**
 * Pricing Calculator for Admin
 *
 * Uses pricing matrix supplied by WordPress.
 * No old-system API is used.
 */

// class PricingCalculator {

//     constructor(options = {}) {

//         this.priceInputSelector =
//             options.priceInputSelector || '#price';

//         this.displayContainerId =
//             options.displayContainerId || 'pricingDisplay';

//         // Pricing matrix coming from WordPress
//         this.pricingData =
//             options.pricingData || {};

//         this.init();
//     }


//     init() {

//         this.priceInput =
//             document.querySelector(this.priceInputSelector);

//         this.displayContainer =
//             document.getElementById(this.displayContainerId);

//         if (!this.priceInput || !this.displayContainer) {

//             console.warn(
//                 'PricingCalculator: Required elements not found'
//             );

//             return;
//         }


//         // Display initial calculation
//         this.updateDisplay();

//         // Recalculate while typing
//         this.priceInput.addEventListener(
//             'input',
//             () => this.updateDisplay()
//         );

//         // Recalculate when input loses focus / changes
//         this.priceInput.addEventListener(
//             'change',
//             () => this.updateDisplay()
//         );
//     }


//     updateDisplay() {

//         const price =
//             parseFloat(this.priceInput.value);

//         this.displayContainer.innerHTML = '';

//         if (!price || price <= 0) {

//             this.displayContainer.innerHTML = `
//                 <div class="pricing-display-empty">
//                     <p>
//                         Enter a price above to see
//                         user-type pricing breakdown
//                     </p>
//                 </div>
//             `;

//             return;
//         }

//         const breakdown =
//             this.generateBreakdown(price);

//         this.displayContainer.innerHTML =
//             breakdown;
//     }


//     generateBreakdown(basePrice) {

//         let html =
//             '<div class="pricing-breakdown">';

//         html +=
//             '<h4>User-Type Pricing Breakdown</h4>';

//         html +=
//             '<div class="pricing-rows">';




//         /*
//          * WordPress returns:
//          *
//          * {
//          *   fabricator: {...},
//          *   designer: {...},
//          *   builder: {...},
//          *   trade: {...},
//          *   homeowner: {...}
//          * }
//          */


//         Object.keys(this.pricingData).forEach(role => {

//             const pricing =
//                 this.pricingData[role];


//             const discount =
//                 parseFloat(pricing.discount) || 0;


//             const discountAmount =
//                 (basePrice * discount) / 100;

//             let finalPrice;
//             let badgeText;

//             const userTypeLabel =
//                 pricing.label || this.formatUserType(role);


//             /*
//              * Trade is Sales Commission.
//              *
//              * Example:
//              * $2369 × 3% = $71.07
//              */
//             if (role === 'trade') {

//                 badgeText =
//                     `x${discount.toFixed(0)}%`;

//                 finalPrice =
//                     discountAmount;

//             }

//             /*
//              * All other roles are discounts.
//              */
//             else {

//                 badgeText =
//                     `-${discount.toFixed(0)}%`;

//                 finalPrice =
//                     basePrice - discountAmount;
//             }


//             html += `
//                 <div class="pricing-row">

//                     <div class="pricing-left">
//                         <span class="user-type">
//                             ${userTypeLabel}
//                         </span>
//                     </div>

//                     <div class="pricing-center">
//                         <span class="discount-badge">
//                             ${badgeText}
//                         </span>
//                     </div>

//                     <div class="pricing-right">
//                         <span class="final-price">
//                             $${finalPrice.toFixed(2)}
//                         </span>
//                     </div>

//                 </div>
//             `;
//         });


//         html += '</div>';
//         html += '</div>';

//         return html;
//     }


//     formatUserType(role) {

//         const roleMap = {

//             homeowner: 'Homeowner',

//             trade: 'Sales Commission',

//             designer: 'Designer',

//             builder: 'Builder',

//             fabricator: 'Fabricator'
//         };

//         return roleMap[role] ||
//             role.charAt(0).toUpperCase() +
//             role.slice(1);
//     }


//     displayError(message) {

//         this.displayContainer.innerHTML = `
//             <div class="pricing-error">
//                 <p>${message}</p>
//             </div>
//         `;
//     }


//     /**
//      * Get calculated price for a specific role
//      */
//     getCalculatedPrice(userType) {

//         const price =
//             parseFloat(this.priceInput.value);

//         if (!price || price <= 0) {
//             return null;
//         }

//         const pricing =
//             this.pricingData[userType];

//         if (!pricing) {
//             return null;
//         }

//         const discount =
//             parseFloat(pricing.discount) || 0;

//         const discountAmount =
//             (price * discount) / 100;


//         // Trade = commission
//         if (userType === 'trade') {

//             return discountAmount;
//         }


//         // Other roles = discounted price
//         return price - discountAmount;
//     }


//     /**
//      * Get all calculated prices
//      */
//     getAllCalculatedPrices() {

//         const price =
//             parseFloat(this.priceInput.value);

//         if (!price || price <= 0) {
//             return null;
//         }

//         const results = {};

//         Object.keys(this.pricingData).forEach(role => {

//             const pricing =
//                 this.pricingData[role];

//             const discount =
//                 parseFloat(pricing.discount) || 0;

//             const discountAmount =
//                 (price * discount) / 100;

//             let finalPrice;


//             if (role === 'trade') {

//                 finalPrice =
//                     discountAmount;

//             } else {

//                 finalPrice =
//                     price - discountAmount;
//             }


//             results[role] = {

//                 base_price: price,

//                 discount_percentage: discount,

//                 discount_amount: discountAmount,

//                 final_price: finalPrice
//             };
//         });


//         return results;
//     }
// }


// // Make available globally
// window.PricingCalculator =
//     PricingCalculator;



/**
 * Pricing Calculator for Admin
 *
 * Uses pricing matrix supplied by WordPress.
 * No old-system API is used.
 */

// class PricingCalculator {

//     constructor(options = {}) {

//         this.priceInputSelector =
//             options.priceInputSelector || '#price';

//         this.displayContainerId =
//             options.displayContainerId || 'pricingDisplay';

//         /*
//          * Pricing data supplied by WordPress
//          *
//          * Example:
//          *
//          * {
//          *     homeowner: { discount: 0 },
//          *     designer: { discount: 10 },
//          *     builder: { discount: 0 },
//          *     fabricator: { discount: 13 },
//          *     trade: { discount: 3 }
//          * }
//          */
//         this.pricingData =
//             options.pricingData || {};

//         this.init();
//     }


//     init() {

//         this.priceInput =
//             document.querySelector(this.priceInputSelector);

//         this.displayContainer =
//             document.getElementById(this.displayContainerId);


//         if (!this.priceInput || !this.displayContainer) {

//             console.warn(
//                 'PricingCalculator: Required elements not found'
//             );

//             return;
//         }


//         /*
//          * Show pricing immediately.
//          *
//          * Empty price is treated as 0.
//          */
//         this.updateDisplay();


//         /*
//          * Recalculate while typing.
//          */
//         this.priceInput.addEventListener(
//             'input',
//             () => this.updateDisplay()
//         );


//         /*
//          * Recalculate when changed.
//          */
//         this.priceInput.addEventListener(
//             'change',
//             () => this.updateDisplay()
//         );
//     }


//     updateDisplay() {

//         let price =
//             parseFloat(this.priceInput.value);


//         /*
//          * Empty price = 0
//          */
//         if (isNaN(price) || price < 0) {
//             price = 0;
//         }


//         const breakdown =
//             this.generateBreakdown(price);


//         this.displayContainer.innerHTML =
//             breakdown;
//     }


//     generateBreakdown(basePrice) {

//         let html =
//             '<div class="pricing-breakdown">';

//         html +=
//             '<h4>User-Type Pricing Breakdown</h4>';

//         html +=
//             '<div class="pricing-rows">';


//         /*
//          * WordPress returns an object:
//          *
//          * {
//          *     homeowner: { discount: 0 },
//          *     designer: { discount: 10 },
//          *     builder: { discount: 0 },
//          *     fabricator: { discount: 13 },
//          *     trade: { discount: 3 }
//          * }
//          */

//         Object.keys(this.pricingData).forEach(role => {

//             const pricing =
//                 this.pricingData[role];


//             const discount =
//                 parseFloat(pricing.discount) || 0;


//             const discountAmount =
//                 (basePrice * discount) / 100;


//             let finalPrice;
//             let badgeText;


//             const userTypeLabel =
//                 pricing.label ||
//                 this.formatUserType(role);


//             /*
//              * Trade = Sales Commission
//              */
//             if (role === 'trade') {

//                 badgeText =
//                     `x${discount.toFixed(0)}%`;

//                 finalPrice =
//                     discountAmount;

//             }


//             /*
//              * All other roles = discounted price
//              */
//             else {

//                 badgeText =
//                     `-${discount.toFixed(0)}%`;

//                 finalPrice =
//                     basePrice - discountAmount;
//             }


//             html += `
//                 <div class="pricing-row">

//                     <div class="pricing-left">
//                         <span class="user-type">
//                             ${userTypeLabel}
//                         </span>
//                     </div>

//                     <div class="pricing-center">
//                         <span class="discount-badge">
//                             ${badgeText}
//                         </span>
//                     </div>

//                     <div class="pricing-right">
//                         <span class="final-price">
//                             $${finalPrice.toFixed(2)}
//                         </span>
//                     </div>

//                 </div>
//             `;
//         });


//         html += '</div>';
//         html += '</div>';


//         return html;
//     }


//     formatUserType(role) {

//         const roleMap = {

//             homeowner: 'Homeowner',

//             trade: 'Sales Commission',

//             designer: 'Designer',

//             builder: 'Builder',

//             fabricator: 'Fabricator'
//         };


//         return roleMap[role] ||
//             role.charAt(0).toUpperCase() +
//             role.slice(1);
//     }


//     displayError(message) {

//         this.displayContainer.innerHTML = `
//             <div class="pricing-error">
//                 <p>${message}</p>
//             </div>
//         `;
//     }


//     /**
//      * Get calculated price for a specific role
//      */
//     getCalculatedPrice(userType) {

//         const price =
//             parseFloat(this.priceInput.value);


//         if (isNaN(price) || price < 0) {
//             return null;
//         }


//         const pricing =
//             this.pricingData[userType];


//         if (!pricing) {
//             return null;
//         }


//         const discount =
//             parseFloat(pricing.discount) || 0;


//         const discountAmount =
//             (price * discount) / 100;


//         /*
//          * Trade = commission
//          */
//         if (userType === 'trade') {

//             return discountAmount;
//         }


//         /*
//          * Other roles = discounted price
//          */
//         return price - discountAmount;
//     }


//     /**
//      * Get all calculated prices
//      */
//     getAllCalculatedPrices() {

//         const price =
//             parseFloat(this.priceInput.value);


//         if (isNaN(price) || price < 0) {
//             return null;
//         }


//         const results = {};


//         Object.keys(this.pricingData).forEach(role => {

//             const pricing =
//                 this.pricingData[role];


//             const discount =
//                 parseFloat(pricing.discount) || 0;


//             const discountAmount =
//                 (price * discount) / 100;


//             let finalPrice;


//             /*
//              * Trade = commission
//              */
//             if (role === 'trade') {

//                 finalPrice =
//                     discountAmount;

//             } else {

//                 finalPrice =
//                     price - discountAmount;
//             }


//             results[role] = {

//                 base_price: price,

//                 discount_percentage: discount,

//                 discount_amount: discountAmount,

//                 final_price: finalPrice
//             };
//         });


//         return results;
//     }
// }


// // Make available globally
// window.PricingCalculator =
//     PricingCalculator;*
//  * Pricing Calculator for Admin
//  *
//  * Uses pricing matrix supplied by WordPress.
//  * No old-system API is used.
 

// class PricingCalculator {

//     constructor(options = {}) {

//         this.priceInputSelector =
//             options.priceInputSelector || '#price';

//         this.displayContainerId =
//             options.displayContainerId || 'pricingDisplay';

//         /*
//          * Pricing data supplied by WordPress
//          *
//          * Example:
//          *
//          * {
//          *     homeowner: { discount: 0 },
//          *     designer: { discount: 10 },
//          *     builder: { discount: 0 },
//          *     fabricator: { discount: 13 },
//          *     trade: { discount: 3 }
//          * }
//          */
//         this.pricingData =
//             options.pricingData || {};

//         this.init();
//     }


//     init() {

//         this.priceInput =
//             document.querySelector(this.priceInputSelector);

//         this.displayContainer =
//             document.getElementById(this.displayContainerId);


//         if (!this.priceInput || !this.displayContainer) {

//             console.warn(
//                 'PricingCalculator: Required elements not found'
//             );

//             return;
//         }


//         /*
//          * Show pricing immediately.
//          *
//          * Empty price is treated as 0.
//          */
//         this.updateDisplay();


//         /*
//          * Recalculate while typing.
//          */
//         this.priceInput.addEventListener(
//             'input',
//             () => this.updateDisplay()
//         );


//         /*
//          * Recalculate when changed.
//          */
//         this.priceInput.addEventListener(
//             'change',
//             () => this.updateDisplay()
//         );
//     }


//     updateDisplay() {

//         let price =
//             parseFloat(this.priceInput.value);


//         /*
//          * Empty price = 0
//          */
//         if (isNaN(price) || price < 0) {
//             price = 0;
//         }


//         const breakdown =
//             this.generateBreakdown(price);


//         this.displayContainer.innerHTML =
//             breakdown;
//     }


//     generateBreakdown(basePrice) {

//         let html =
//             '<div class="pricing-breakdown">';

//         html +=
//             '<h4>User-Type Pricing Breakdown</h4>';

//         html +=
//             '<div class="pricing-rows">';


//         /*
//          * WordPress returns an object:
//          *
//          * {
//          *     homeowner: { discount: 0 },
//          *     designer: { discount: 10 },
//          *     builder: { discount: 0 },
//          *     fabricator: { discount: 13 },
//          *     trade: { discount: 3 }
//          * }
//          */

//         Object.keys(this.pricingData).forEach(role => {

//             const pricing =
//                 this.pricingData[role];


//             const discount =
//                 parseFloat(pricing.discount) || 0;


//             const discountAmount =
//                 (basePrice * discount) / 100;


//             let finalPrice;
//             let badgeText;


//             const userTypeLabel =
//                 pricing.label ||
//                 this.formatUserType(role);


//             /*
//              * Trade = Sales Commission
//              */
//             if (role === 'trade') {

//                 badgeText =
//                     `x${discount.toFixed(0)}%`;

//                 finalPrice =
//                     discountAmount;

//             }


//             /*
//              * All other roles = discounted price
//              */
//             else {

//                 badgeText =
//                     `-${discount.toFixed(0)}%`;

//                 finalPrice =
//                     basePrice - discountAmount;
//             }


//             html += `
//                 <div class="pricing-row">

//                     <div class="pricing-left">
//                         <span class="user-type">
//                             ${userTypeLabel}
//                         </span>
//                     </div>

//                     <div class="pricing-center">
//                         <span class="discount-badge">
//                             ${badgeText}
//                         </span>
//                     </div>

//                     <div class="pricing-right">
//                         <span class="final-price">
//                             $${finalPrice.toFixed(2)}
//                         </span>
//                     </div>

//                 </div>
//             `;
//         });


//         html += '</div>';
//         html += '</div>';


//         return html;
//     }


//     formatUserType(role) {

//         const roleMap = {

//             homeowner: 'Homeowner',

//             trade: 'Sales Commission',

//             designer: 'Designer',

//             builder: 'Builder',

//             fabricator: 'Fabricator'
//         };


//         return roleMap[role] ||
//             role.charAt(0).toUpperCase() +
//             role.slice(1);
//     }


//     displayError(message) {

//         this.displayContainer.innerHTML = `
//             <div class="pricing-error">
//                 <p>${message}</p>
//             </div>
//         `;
//     }


//     /**
//      * Get calculated price for a specific role
//      */
//     getCalculatedPrice(userType) {

//         const price =
//             parseFloat(this.priceInput.value);


//         if (isNaN(price) || price < 0) {
//             return null;
//         }


//         const pricing =
//             this.pricingData[userType];


//         if (!pricing) {
//             return null;
//         }


//         const discount =
//             parseFloat(pricing.discount) || 0;


//         const discountAmount =
//             (price * discount) / 100;


//         /*
//          * Trade = commission
//          */
//         if (userType === 'trade') {

//             return discountAmount;
//         }


//         /*
//          * Other roles = discounted price
//          */
//         return price - discountAmount;
//     }


//     /**
//      * Get all calculated prices
//      */
//     getAllCalculatedPrices() {

//         const price =
//             parseFloat(this.priceInput.value);


//         if (isNaN(price) || price < 0) {
//             return null;
//         }


//         const results = {};


//         Object.keys(this.pricingData).forEach(role => {

//             const pricing =
//                 this.pricingData[role];


//             const discount =
//                 parseFloat(pricing.discount) || 0;


//             const discountAmount =
//                 (price * discount) / 100;


//             let finalPrice;


//             /*
//              * Trade = commission
//              */
//             if (role === 'trade') {

//                 finalPrice =
//                     discountAmount;

//             } else {

//                 finalPrice =
//                     price - discountAmount;
//             }


//             results[role] = {

//                 base_price: price,

//                 discount_percentage: discount,

//                 discount_amount: discountAmount,

//                 final_price: finalPrice
//             };
//         });


//         return results;
//     }
// }


// // Make available globally
// window.PricingCalculator =
//     PricingCalculator;


/**
 * Pricing Calculator
 *
 * Supports:
 *
 * 1. Add Product
 *    - Uses pricingData supplied by WordPress
 *
 * 2. Edit Product
 *    - Falls back to the existing pricing API
 */

class PricingCalculator {

    constructor(options = {}) {

        this.priceInputSelector =
            options.priceInputSelector || '#price';

        this.displayContainerId =
            options.displayContainerId || 'pricingDisplay';

        /*
         * Add Product supplies this directly.
         *
         * Example:
         *
         * {
         *     homeowner: { discount: 0 },
         *     designer: { discount: 10 },
         *     builder: { discount: 0 },
         *     fabricator: { discount: 13 },
         *     trade: { discount: 3 }
         * }
         */
        this.pricingData =
            options.pricingData || null;


        /*
         * Edit Product can continue using
         * the existing API.
         */
        this.apiUrl =
            options.apiUrl ||
            '/api/pricing-api.php';


        this.init();
    }


    init() {

        this.priceInput =
            document.querySelector(
                this.priceInputSelector
            );

        this.displayContainer =
            document.getElementById(
                this.displayContainerId
            );


        if (!this.priceInput ||
            !this.displayContainer) {

            console.warn(
                'PricingCalculator: Required elements not found'
            );

            return;
        }


        /*
         * ADD PRODUCT
         *
         * If WordPress supplied pricing data,
         * use it directly.
         */
        if (this.pricingData) {

            this.pricingData =
                this.normalizePricingData(
                    this.pricingData
                );

            this.updateDisplay();

        }


        /*
         * EDIT PRODUCT
         *
         * If no pricingData was supplied,
         * use the existing API.
         */
        else {

            this.loadPricingData();

        }


        /*
         * Recalculate while typing.
         */
        this.priceInput.addEventListener(
            'input',
            () => this.updateDisplay()
        );


        /*
         * Recalculate on change.
         */
        this.priceInput.addEventListener(
            'change',
            () => this.updateDisplay()
        );
    }


    /**
     * Convert WordPress object OR old API array
     * into one consistent array format.
     */
    normalizePricingData(data) {

        /*
         * WordPress format:
         *
         * {
         *     homeowner: { discount: 0 },
         *     designer: { discount: 10 }
         * }
         */
        if (
            data &&
            !Array.isArray(data) &&
            typeof data === 'object'
        ) {

            return Object.keys(data).map(role => {

                const pricing =
                    data[role] || {};

                return {

                    role: role,

                    discount_percentage:
                        parseFloat(
                            pricing.discount
                        ) || 0,

                    label:
                        pricing.label || null
                };
            });
        }


        /*
         * Old API format:
         *
         * [
         *     {
         *         role: 'designer',
         *         discount_percentage: 10
         *     }
         * ]
         */
        if (Array.isArray(data)) {

            return data.map(pricing => {

                return {

                    role:
                        pricing.role || '',

                    discount_percentage:
                        parseFloat(
                            pricing.discount_percentage ??
                            pricing.discount ??
                            0
                        ) || 0,

                    label:
                        pricing.label || null
                };
            });
        }


        return [];
    }


    /**
     * Load pricing from old API.
     *
     * This is used by Edit Product
     * when pricingData wasn't supplied.
     */
    async loadPricingData() {

        try {

            const response =
                await fetch(
                    `${this.apiUrl}?action=get_all_pricing`
                );


            const data =
                await response.json();


            if (
                data.success &&
                data.pricing
            ) {

                this.pricingData =
                    this.normalizePricingData(
                        data.pricing
                    );


                this.updateDisplay();

            }

            else {

                console.warn(
                    'Failed to load pricing data:',
                    data.message
                );

                this.displayError(
                    'Could not load pricing data'
                );
            }

        }

        catch (error) {

            console.error(
                'Pricing API error:',
                error
            );

            this.displayError(
                'Could not connect to pricing service'
            );
        }
    }


    /**
     * Update pricing display.
     */
    updateDisplay() {

        let price =
            parseFloat(
                this.priceInput.value
            );


        /*
         * Empty price = 0
         */
        if (
            isNaN(price) ||
            price < 0
        ) {

            price = 0;
        }


        /*
         * If pricing hasn't loaded yet,
         * don't try to calculate.
         */
        if (
            !Array.isArray(this.pricingData)
        ) {

            return;
        }


        const breakdown =
            this.generateBreakdown(price);


        this.displayContainer.innerHTML =
            breakdown;
    }


    /**
     * Generate pricing table.
     */
    generateBreakdown(basePrice) {

        let html =
            '<div class="pricing-breakdown">';


        html +=
            '<h4>User-Type Pricing Breakdown</h4>';


        html +=
            '<div class="pricing-rows">';


        this.pricingData.forEach(
            pricing => {

                const role =
                    pricing.role;


                const discount =
                    parseFloat(
                        pricing.discount_percentage
                    ) || 0;


                const discountAmount =
                    (
                        basePrice *
                        discount
                    ) / 100;


                let finalPrice;
                let badgeText;


                const userTypeLabel =
                    pricing.label ||
                    this.formatUserType(role);


                /*
                 * Trade = Sales Commission
                 */
                if (role === 'trade') {

                    badgeText =
                        `x${discount.toFixed(0)}%`;

                    finalPrice =
                        discountAmount;

                }


                /*
                 * All other roles = discounted price
                 */
                else {

                    badgeText =
                        `-${discount.toFixed(0)}%`;

                    finalPrice =
                        basePrice -
                        discountAmount;
                }


                html += `
                    <div class="pricing-row">

                        <div class="pricing-left">

                            <span class="user-type">
                                ${userTypeLabel}
                            </span>

                        </div>


                        <div class="pricing-center">

                            <span class="discount-badge">
                                ${badgeText}
                            </span>

                        </div>


                        <div class="pricing-right">

                            <span class="final-price">
                                $${finalPrice.toFixed(2)}
                            </span>

                        </div>

                    </div>
                `;
            }
        );


        html += '</div>';
        html += '</div>';


        return html;
    }


    formatUserType(role) {

        const roleMap = {

            homeowner: 'Homeowner',

            trade: 'Sales Commission',

            designer: 'Designer',

            builder: 'Builder',

            fabricator: 'Fabricator'
        };


        return roleMap[role] ||
            role.charAt(0).toUpperCase() +
            role.slice(1);
    }


    displayError(message) {

        if (!this.displayContainer) {
            return;
        }


        this.displayContainer.innerHTML = `
            <div class="pricing-error">

                <p>${message}</p>

            </div>
        `;
    }


    /**
     * Get calculated price for one role.
     */
    getCalculatedPrice(userType) {

        let price =
            parseFloat(
                this.priceInput.value
            );


        if (
            isNaN(price) ||
            price < 0
        ) {

            return null;
        }


        const pricing =
            this.pricingData.find(
                item =>
                    item.role === userType
            );


        if (!pricing) {
            return null;
        }


        const discount =
            parseFloat(
                pricing.discount_percentage
            ) || 0;


        const discountAmount =
            (
                price *
                discount
            ) / 100;


        /*
         * Trade = commission.
         */
        if (userType === 'trade') {

            return discountAmount;
        }


        /*
         * Other roles = discounted price.
         */
        return price - discountAmount;
    }


    /**
     * Get all calculated prices.
     */
    getAllCalculatedPrices() {

        let price =
            parseFloat(
                this.priceInput.value
            );


        if (
            isNaN(price) ||
            price < 0
        ) {

            return null;
        }


        const results = {};


        this.pricingData.forEach(
            pricing => {

                const discount =
                    parseFloat(
                        pricing.discount_percentage
                    ) || 0;


                const discountAmount =
                    (
                        price *
                        discount
                    ) / 100;


                let finalPrice;


                /*
                 * Trade = commission.
                 */
                if (
                    pricing.role === 'trade'
                ) {

                    finalPrice =
                        discountAmount;

                }

                else {

                    finalPrice =
                        price -
                        discountAmount;
                }


                results[pricing.role] = {

                    base_price: price,

                    discount_percentage:
                        discount,

                    discount_amount:
                        discountAmount,

                    final_price:
                        finalPrice
                };
            }
        );


        return results;
    }
}


/*
 * Make available globally.
 */
window.PricingCalculator =
    PricingCalculator;
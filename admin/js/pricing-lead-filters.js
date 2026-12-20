/*
|--------------------------------------------------------------------------
| TOGGLE FILTERS
|--------------------------------------------------------------------------
*/

window.toggleFilters = function (event) {
    if (event) {
        event.preventDefault();
    }

    const container = document.getElementById('filtersContainer');

    if (!container) {
        return;
    }

    container.classList.toggle('collapsed');

    localStorage.setItem(
        'filtersCollapsed',
        container.classList.contains('collapsed')
    );
};


/*
|--------------------------------------------------------------------------
| MAIN JQUERY READY
|--------------------------------------------------------------------------
*/

jQuery(document).ready(function ($) {

    /*
    |--------------------------------------------------------------------------
    | RESTORE FILTER COLLAPSED STATE
    |--------------------------------------------------------------------------
    */

    const filterContainer = document.getElementById('filtersContainer');

    if (
        filterContainer &&
        localStorage.getItem('filtersCollapsed') === 'true'
    ) {
        filterContainer.classList.add('collapsed');
    }


    /*
    |--------------------------------------------------------------------------
    | PRICING LEADS FILTERS
    |--------------------------------------------------------------------------
    */

    window.applyPricingLeadFilters = function () {

        const search = $('#searchLeads')
            .val()
            .toLowerCase()
            .trim();

        const customerType = $('#filterCustomerType')
            .val()
            .toLowerCase();

        const tradeStatus = $('#filterTradeStatus')
            .val()
            .toLowerCase();

        const emailVerified = $('#filterEmailVerified')
            .is(':checked');

        const phoneVerified = $('#filterPhoneVerified')
            .is(':checked');

        const dateFrom = $('#dateFrom').val();

        const dateTo = $('#dateTo').val();

        const leads = Array.isArray(window.pricingLeads)
            ? window.pricingLeads
            : [];

        let visibleCount = 0;


        /*
        |--------------------------------------------------------------------------
        | FILTER EXISTING LEAD ROWS
        |--------------------------------------------------------------------------
        */

        $('tbody tr[data-lead-id]').each(function () {

            const row = $(this);

            const leadID = parseInt(
                row.attr('data-lead-id'),
                10
            );

            const lead = leads.find(function (item) {
                return parseInt(item.id, 10) === leadID;
            });

            if (!lead) {
                row.hide();
                return;
            }


            /*
            |--------------------------------------------------------------------------
            | LEAD DATA
            |--------------------------------------------------------------------------
            */

            const name = String(
                lead.name || ''
            ).toLowerCase();

            const email = String(
                lead.email || ''
            ).toLowerCase();

            const phone = String(
                lead.phone || ''
            ).toLowerCase();

            const company = String(
                lead.company_name || ''
            ).toLowerCase();

            const type = String(
                lead.customer_type || ''
            ).toLowerCase();

            const status = String(
                lead.approval_status || ''
            ).toLowerCase();

            const emailStatus = lead.email_verified;

            const phoneStatus = lead.phone_verified;

            const rowDate = String(
                lead.created_at || ''
            ).substring(0, 10);

            let match = true;


            /*
            |--------------------------------------------------------------------------
            | SEARCH
            |--------------------------------------------------------------------------
            */

            if (search) {

                const searchableText =
                    name + ' ' +
                    email + ' ' +
                    phone + ' ' +
                    company;

                if (!searchableText.includes(search)) {
                    match = false;
                }
            }


            /*
            |--------------------------------------------------------------------------
            | CUSTOMER TYPE
            |--------------------------------------------------------------------------
            */

            if (
                customerType &&
                type !== customerType
            ) {
                match = false;
            }


            /*
            |--------------------------------------------------------------------------
            | TRADE STATUS
            |--------------------------------------------------------------------------
            */

            if (
                tradeStatus &&
                status !== tradeStatus
            ) {
                match = false;
            }


            /*
            |--------------------------------------------------------------------------
            | EMAIL VERIFIED
            |--------------------------------------------------------------------------
            */

            if (emailVerified) {

                const verified =
                    emailStatus === true ||
                    emailStatus === 1 ||
                    emailStatus === '1' ||
                    emailStatus === 'true' ||
                    emailStatus === 'yes';

                if (!verified) {
                    match = false;
                }
            }


            /*
            |--------------------------------------------------------------------------
            | PHONE VERIFIED
            |--------------------------------------------------------------------------
            */

            if (phoneVerified) {

                const verified =
                    phoneStatus === true ||
                    phoneStatus === 1 ||
                    phoneStatus === '1' ||
                    phoneStatus === 'true' ||
                    phoneStatus === 'yes';

                if (!verified) {
                    match = false;
                }
            }


            /*
            |--------------------------------------------------------------------------
            | DATE FROM
            |--------------------------------------------------------------------------
            */

            if (
                dateFrom &&
                rowDate < dateFrom
            ) {
                match = false;
            }


            /*
            |--------------------------------------------------------------------------
            | DATE TO
            |--------------------------------------------------------------------------
            */

            if (
                dateTo &&
                rowDate > dateTo
            ) {
                match = false;
            }


            /*
            |--------------------------------------------------------------------------
            | SHOW / HIDE
            |--------------------------------------------------------------------------
            */

            if (match) {
                row.show();
                visibleCount++;
            } else {
                row.hide();
            }

        });


        /*
        |--------------------------------------------------------------------------
        | UPDATE COUNT
        |--------------------------------------------------------------------------
        */

        $('#recordCount').text(
            'Showing ' +
            visibleCount +
            ' of ' +
            $('tbody tr[data-lead-id]').length +
            ' leads'
        );

    };


    /*
    |--------------------------------------------------------------------------
    | FILTER EVENTS
    |--------------------------------------------------------------------------
    */

    $(document).on(
        'keyup change input',
        '#searchLeads, ' +
        '#filterCustomerType, ' +
        '#filterTradeStatus, ' +
        '#filterEmailVerified, ' +
        '#filterPhoneVerified, ' +
        '#dateFrom, ' +
        '#dateTo',
        function () {

            applyPricingLeadFilters();

        }
    );


    /*
    |--------------------------------------------------------------------------
    | CLEAR ALL FILTERS
    |--------------------------------------------------------------------------
    */

    $(document).on(
        'click',
        '.btn-clear-filters',
        function (e) {

            e.preventDefault();
            e.stopPropagation();

            $('#searchLeads').val('');
            $('#filterCustomerType').val('');
            $('#filterTradeStatus').val('');

            $('#filterEmailVerified')
                .prop('checked', false);

            $('#filterPhoneVerified')
                .prop('checked', false);

            $('#dateFrom').val('');
            $('#dateTo').val('');

            $('.stat-card[data-stat]')
                .removeClass('active');

            applyPricingLeadFilters();

        }
    );


    /*
    |--------------------------------------------------------------------------
    | STAT CARD FILTERS
    |--------------------------------------------------------------------------
    */

    $(document).on(
        'click',
        '.stat-card[data-stat]',
        function (e) {

            e.preventDefault();

            const stat = $(this).attr('data-stat');


            /*
            | Clear filters
            */

            $('#searchLeads').val('');
            $('#filterCustomerType').val('');
            $('#filterTradeStatus').val('');

            $('#filterEmailVerified')
                .prop('checked', false);

            $('#filterPhoneVerified')
                .prop('checked', false);

            $('#dateFrom').val('');
            $('#dateTo').val('');


            /*
            | Apply stat filter
            */

            switch (stat) {

                case 'total-leads':
                    break;

                case 'email-verified':

                    $('#filterEmailVerified')
                        .prop('checked', true);

                    break;

                case 'phone-verified':

                    $('#filterPhoneVerified')
                        .prop('checked', true);

                    break;

                case 'homeowners':

                    $('#filterCustomerType')
                        .val('homeowner');

                    break;

                case 'trade-professionals':

                    $('#filterCustomerType')
                        .val('trade');

                    break;

                case 'pending-trade-approval':

                    $('#filterCustomerType')
                        .val('trade');

                    $('#filterTradeStatus')
                        .val('pending');

                    break;
            }


            /*
            | Active card
            */

            $('.stat-card[data-stat]')
                .removeClass('active');

            $(this)
                .addClass('active');


            /*
            | Apply
            */

            applyPricingLeadFilters();

        }
    );


    /*
    |--------------------------------------------------------------------------
    | INITIAL PRICING LEAD FILTER
    |--------------------------------------------------------------------------
    */

    applyPricingLeadFilters();


    /*
    |--------------------------------------------------------------------------
    | CONTACT ENTRIES
    |--------------------------------------------------------------------------
    */

    let contactSearchTimer = null;


    function loadContactEntries() {

        const search = $('#contactSearch')
            .val()
            .trim();

        const status = $('#contactStatus')
            .val();


        $.ajax({

            url: 'api/contact-entries-api.php',

            type: 'POST',

            dataType: 'json',

            data: {
                search: search,
                status: status
            },


            beforeSend: function () {

                $('#contactEntriesBody').html(`
                    <tr>
                        <td colspan="8"
                            style="text-align:center;padding:25px;">
                            Loading...
                        </td>
                    </tr>
                `);

            },


            success: function (response) {

                console.log(
                    'Contact entries response:',
                    response
                );


                if (
                    !response ||
                    !response.success
                ) {

                    $('#contactEntriesBody').html(`
                        <tr>
                            <td colspan="8"
                                style="text-align:center;padding:25px;">
                                ${
                                    response && response.message
                                        ? response.message
                                        : 'Unable to load contact entries.'
                                }
                            </td>
                        </tr>
                    `);

                    $('#contactResultCount').text('0');

                    return;
                }


                renderContactEntries(
                    response.entries
                );


                $('#contactResultCount')
                    .text(response.count);

            },


            error: function (xhr, status, error) {

                console.error(
                    'Contact Entries AJAX Error:',
                    error
                );

                console.error(
                    'Server response:',
                    xhr.responseText
                );


                $('#contactEntriesBody').html(`
                    <tr>
                        <td colspan="8"
                            style="text-align:center;padding:25px;">
                            Failed to load contact entries.
                        </td>
                    </tr>
                `);

                $('#contactResultCount').text('0');

            }

        });

    }


    /*
    |--------------------------------------------------------------------------
    | RENDER CONTACT ENTRIES
    |--------------------------------------------------------------------------
    */

    function renderContactEntries(entries) {

        const tbody = $('#contactEntriesBody');

        tbody.empty();


        if (
            !Array.isArray(entries) ||
            entries.length === 0
        ) {

            tbody.html(`
                <tr>
                    <td colspan="8"
                        style="text-align:center;padding:25px;">
                        No contact entries found.
                    </td>
                </tr>
            `);

            return;
        }


        entries.forEach(function (entry) {

            const date = String(
                entry.created_at || ''
            ).substring(0, 19);

            const status = entry.status || 'new';


            const row = `
                <tr data-contact-id="${entry.id}">

                    <td>
                        ${escapeContactHtml(entry.id)}
                    </td>

                    <td>
                        ${escapeContactHtml(entry.name)}
                    </td>

                    <td>
                        ${escapeContactHtml(entry.email)}
                    </td>

                    <td>
                        ${escapeContactHtml(entry.phone || '-')}
                    </td>

                    <td>
                        ${escapeContactHtml(entry.subject)}
                    </td>

                    <td>
                        <span class="contact-status">
                            ${escapeContactHtml(status)}
                        </span>
                    </td>

                    <td>
                        ${escapeContactHtml(date)}
                    </td>

                    <td>
                        <button
                            type="button"
                            class="contact-view-btn"
                            data-contact-id="${entry.id}">
                            VIEW
                        </button>
                    </td>

                </tr>
            `;

            tbody.append(row);

        });

    }


    /*
    |--------------------------------------------------------------------------
    | ESCAPE CONTACT HTML
    |--------------------------------------------------------------------------
    */

    function escapeContactHtml(value) {

        return $('<div>')
            .text(value ?? '')
            .html();

    }


    /*
    |--------------------------------------------------------------------------
    | CONTACT SEARCH
    |--------------------------------------------------------------------------
    */

    $(document).on(
        'input',
        '#contactSearch',
        function () {

            clearTimeout(
                contactSearchTimer
            );

            contactSearchTimer =
                setTimeout(function () {

                    loadContactEntries();

                }, 300);

        }
    );


    /*
    |--------------------------------------------------------------------------
    | CONTACT STATUS FILTER
    |--------------------------------------------------------------------------
    */

    $(document).on(
        'change',
        '#contactStatus',
        function () {

            loadContactEntries();

        }
    );


    /*
    |--------------------------------------------------------------------------
    | CLEAR CONTACT FILTERS
    |--------------------------------------------------------------------------
    */

    $(document).on(
        'click',
        '#clearContactFilters',
        function (e) {

            e.preventDefault();

            $('#contactSearch').val('');

            $('#contactStatus').val('');

            loadContactEntries();

        }
    );


    /*
    |--------------------------------------------------------------------------
    | VIEW CONTACT ENTRY
    |--------------------------------------------------------------------------
    */

    $(document).on(
        'click',
        '.contact-view-btn',
        function (e) {

            e.preventDefault();

            const contactId =
                $(this).attr('data-contact-id');


            console.log(
                'Contact ID:',
                contactId
            );


            if (!contactId) {

                alert(
                    'Contact ID is missing.'
                );

                return;
            }


            $('#contactModal').show();


            $.ajax({

                url: 'api/contact-entry-view.php',

                type: 'POST',

                dataType: 'json',

                data: {
                    id: contactId
                },


                success: function (response) {

                    console.log(
                        'View response:',
                        response
                    );


                    if (
                        !response.success ||
                        !response.entry
                    ) {

                        alert(
                            response.message ||
                            'Contact entry not found.'
                        );

                        return;
                    }


                    const entry =
                        response.entry;


                    console.log(
                        'Entry data:',
                        entry
                    );


                    $('#contactName')
                        .text(
                            entry.name || 'N/A'
                        );


                    $('#contactEmail')
                        .text(
                            entry.email || 'N/A'
                        );


                    $('#contactPhone')
                        .text(
                            entry.phone || 'N/A'
                        );


                    $('#contactSubject')
                        .text(
                            entry.subject || 'N/A'
                        );


                    $('#contactDetailStatus')
                        .text(
                            entry.status || 'N/A'
                        );


                    $('#contactDate')
                        .text(
                            entry.created_at
                                ? String(
                                    entry.created_at
                                ).substring(0, 19)
                                : 'N/A'
                        );


                    $('#contactMessage')
                        .text(
                            entry.message ||
                            'No message'
                        );


                    /*
                    |--------------------------------------------------------------------------
                    | UPDATE STATUS IN TABLE
                    |--------------------------------------------------------------------------
                    |
                    | NEW -> READ
                    |
                    */

                    if (
                        String(entry.status)
                            .toLowerCase() === 'read'
                    ) {

                        const row = $(
                            '#contactEntriesBody tr[data-contact-id="' +
                            entry.id +
                            '"]'
                        );


                        if (row.length) {

                            row.find(
                                '.contact-status'
                            ).text('read');

                        }
                    }


                    /*
                    |--------------------------------------------------------------------------
                    | SHOW POPUP
                    |--------------------------------------------------------------------------
                    */

                    $('#contactModal')
                        .fadeIn(200);

                },


                error: function (
                    xhr,
                    status,
                    error
                ) {

                    console.error(
                        'VIEW AJAX ERROR:',
                        error
                    );

                    console.error(
                        'HTTP STATUS:',
                        xhr.status
                    );

                    console.error(
                        'RESPONSE:',
                        xhr.responseText
                    );


                    alert(
                        'Unable to load contact entry.'
                    );

                }

            });

        }
    );


    /*
    |--------------------------------------------------------------------------
    | CLOSE CONTACT POPUP
    |--------------------------------------------------------------------------
    */

    $(document).on(
        'click',
        '#closeContactModal',
        function (e) {

            e.preventDefault();

            e.stopPropagation();

            $('#contactModal')
                .fadeOut(200);

        }
    );


    /*
    |--------------------------------------------------------------------------
    | CLOSE POPUP OUTSIDE
    |--------------------------------------------------------------------------
    */

    $(document).on(
        'click',
        '#contactModal',
        function (e) {

            if (
                $(e.target).is(
                    '#contactModal'
                )
            ) {

                $('#contactModal')
                    .fadeOut(200);

            }

        }
    );


    /*
    |--------------------------------------------------------------------------
    | LOAD CONTACT ENTRIES
    |--------------------------------------------------------------------------
    */

    loadContactEntries();


    /*
    |--------------------------------------------------------------------------
    | NEWSLETTER SUBSCRIBERS
    |--------------------------------------------------------------------------
    */

    let newsletterSearchTimer = null;


    function loadNewsletterSubscribers() {

        const search = $('#newsletterSearch')
            .val()
            .trim();


        $.ajax({

            url: 'api/newsletter-subscribers-api.php',

            type: 'POST',

            dataType: 'json',

            data: {
                search: search
            },


            beforeSend: function () {

                $('#newsletterSubscribersBody').html(`
                    <tr>
                        <td colspan="6"
                            style="text-align:center;padding:25px;">
                            Loading...
                        </td>
                    </tr>
                `);

            },


            success: function (response) {

                console.log(
                    'Newsletter subscribers response:',
                    response
                );


                if (
                    !response ||
                    !response.success
                ) {

                    $('#newsletterSubscribersBody').html(`
                        <tr>
                            <td colspan="6"
                                style="text-align:center;padding:25px;">
                                ${
                                    response &&
                                    response.message
                                        ? escapeNewsletterHtml(
                                            response.message
                                        )
                                        : 'Unable to load newsletter subscribers.'
                                }
                            </td>
                        </tr>
                    `);

                    $('#newsletterResultCount')
                        .text('0');

                    return;
                }


                renderNewsletterSubscribers(
                    response.subscribers
                );


                $('#newsletterResultCount')
                    .text(response.count);

            },


            error: function (
                xhr,
                status,
                error
            ) {

                console.error(
                    'Newsletter Subscribers AJAX Error:',
                    error
                );

                console.error(
                    'Server response:',
                    xhr.responseText
                );


                $('#newsletterSubscribersBody').html(`
                    <tr>
                        <td colspan="6"
                            style="text-align:center;padding:25px;">
                            Failed to load newsletter subscribers.
                        </td>
                    </tr>
                `);


                $('#newsletterResultCount')
                    .text('0');

            }

        });

    }


    /*
    |--------------------------------------------------------------------------
    | RENDER NEWSLETTER SUBSCRIBERS
    |--------------------------------------------------------------------------
    */

    function renderNewsletterSubscribers(
        subscribers
    ) {

        const tbody =
            $('#newsletterSubscribersBody');


        tbody.empty();


        if (
            !Array.isArray(subscribers) ||
            subscribers.length === 0
        ) {

            tbody.html(`
                <tr>
                    <td colspan="6"
                        style="text-align:center;padding:25px;">
                        No newsletter subscribers found.
                    </td>
                </tr>
            `);

            return;
        }


        subscribers.forEach(
            function (subscriber) {

                const date =
                    String(
                        subscriber.created_at || ''
                    ).substring(0, 19);


                const row = `
                    <tr data-newsletter-id="${escapeNewsletterHtml(subscriber.id)}">

                        <td>
                            ${escapeNewsletterHtml(
                                subscriber.id
                            )}
                        </td>

                        <td>
                            ${escapeNewsletterHtml(
                                subscriber.fname || '-'
                            )}
                        </td>

                        <td>
                            ${escapeNewsletterHtml(
                                subscriber.lname || '-'
                            )}
                        </td>

                        <td>
                            ${escapeNewsletterHtml(
                                subscriber.email || '-'
                            )}
                        </td>

                        <td>
                            <select
                                class="newsletter-status-select"
                                data-newsletter-id="${escapeNewsletterHtml(subscriber.id)}"
                                data-previous-value="${escapeNewsletterHtml(
                                    subscriber.status || 'new'
                                )}"
                            >
                                <option
                                    value="new"
                                    ${
                                        String(subscriber.status || 'new').toLowerCase() === 'new'
                                            ? 'selected'
                                            : ''
                                    }
                                >
                                    New
                                </option>

                                <option
                                    value="contacted"
                                    ${
                                        String(subscriber.status || 'new').toLowerCase() === 'contacted'
                                            ? 'selected'
                                            : ''
                                    }
                                >
                                    Contacted
                                </option>
                            </select>
                        </td>

                        <td>
                            ${escapeNewsletterHtml(
                                date || '-'
                            )}
                        </td>

                    </tr>
                `;


                tbody.append(row);

            }
        );

    }


    /*
    |--------------------------------------------------------------------------
    | ESCAPE NEWSLETTER HTML
    |--------------------------------------------------------------------------
    */

    function escapeNewsletterHtml(value) {

        return $('<div>')
            .text(value ?? '')
            .html();

    }


    /*
    |--------------------------------------------------------------------------
    | NEWSLETTER STATUS UPDATE
    |--------------------------------------------------------------------------
    */

    $(document).on(
        'change',
        '.newsletter-status-select',
        function () {

            const select = $(this);

            const subscriberId =
                select.data('newsletter-id');

            const newStatus =
                String(select.val() || 'new')
                    .toLowerCase();

            const previousStatus =
                select.attr('data-previous-value') ||
                'new';


            if (
                !['new', 'contacted'].includes(
                    newStatus
                )
            ) {

                select.val(previousStatus);

                return;
            }


            select.prop(
                'disabled',
                true
            );


            $.ajax({

                url: 'api/newsletter-subscribers-api.php',

                type: 'POST',

                dataType: 'json',

                data: {
                    action: 'update_status',
                    id: subscriberId,
                    status: newStatus
                },


                success: function (response) {

                    if (
                        !response ||
                        !response.success
                    ) {

                        select.val(
                            previousStatus
                        );

                        alert(
                            response &&
                            response.message
                                ? response.message
                                : 'Unable to update subscriber status.'
                        );

                        return;
                    }


                    select.attr(
                        'data-previous-value',
                        newStatus
                    );


                    console.log(
                        'Newsletter subscriber status updated:',
                        subscriberId,
                        newStatus
                    );

                },


                error: function (
                    xhr,
                    status,
                    error
                ) {

                    console.error(
                        'Newsletter status update error:',
                        error
                    );

                    console.error(
                        'Server response:',
                        xhr.responseText
                    );


                    select.val(
                        previousStatus
                    );


                    alert(
                        'Unable to update subscriber status. Please try again.'
                    );

                },


                complete: function () {

                    select.prop(
                        'disabled',
                        false
                    );

                }

            });

        }
    );


    /*
    |--------------------------------------------------------------------------
    | NEWSLETTER SEARCH
    |--------------------------------------------------------------------------
    */

    $(document).on(
        'input',
        '#newsletterSearch',
        function () {

            clearTimeout(
                newsletterSearchTimer
            );


            newsletterSearchTimer =
                setTimeout(
                    function () {

                        loadNewsletterSubscribers();

                    },
                    300
                );

        }
    );


    /*
    |--------------------------------------------------------------------------
    | CLEAR NEWSLETTER FILTER
    |--------------------------------------------------------------------------
    */

    $(document).on(
        'click',
        '#clearNewsletterFilters',
        function (e) {

            e.preventDefault();


            $('#newsletterSearch')
                .val('');


            loadNewsletterSubscribers();

        }
    );


    /*
    |--------------------------------------------------------------------------
    | INITIAL NEWSLETTER LOAD
    |--------------------------------------------------------------------------
    */

    loadNewsletterSubscribers();

});


/*
|--------------------------------------------------------------------------
| FOLLOW-UP STATUS UPDATE
|--------------------------------------------------------------------------
*/

document.addEventListener(
    'change',
    async function (event) {

        const select =
            event.target.closest(
                '.crp-followup-status'
            );


        if (!select) {
            return;
        }


        const userId =
            select.dataset.userId;


        const newStatus =
            select.value;


        const previousStatus =
            select.dataset.previousValue ||
            'New';


        select.disabled = true;


        try {

            const response =
                await fetch(
                    pricingLeadsApiUrl + '/update-follow-up',
                    {
                        method: 'POST',

                        headers: {
                            'Content-Type':
                                'application/json',

                            'Accept':
                                'application/json'
                        },

                        body: JSON.stringify({
                            user_id:
                                parseInt(
                                    userId,
                                    10
                                ),

                            follow_up_status:
                                newStatus
                        })
                    }
                );


            const data =
                await response.json();


            if (
                !response.ok ||
                !data.success
            ) {

                throw new Error(
                    data.message ||
                    'Unable to save status.'
                );

            }


            select.dataset.previousValue =
                newStatus;


            console.log(
                'Follow-up status saved successfully.'
            );


        } catch (error) {

            console.error(
                'Follow-up update error:',
                error
            );


            select.value =
                previousStatus;


            alert(
                'Unable to save follow-up status. Please try again.'
            );


        } finally {

            select.disabled = false;

        }

    }
);
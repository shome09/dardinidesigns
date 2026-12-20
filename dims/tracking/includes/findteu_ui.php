<?php

function renderFindTeuInterface($csrf_token, $api_base = 'api') {
    ?>
    <div class="findteu-modal" id="findteuModal" role="dialog" aria-modal="true" aria-labelledby="findteuModalTitle" hidden>
        <div class="findteu-modal-card">
            <div class="findteu-modal-header">
                <h2 id="findteuModalTitle">FindTEU Tracking</h2>
                <button type="button" class="findteu-close" aria-label="Close FindTEU details">×</button>
            </div>
            <div class="findteu-modal-body" id="findteuModalBody"></div>
        </div>
    </div>
    <style>
        .btn-findteu { background: #1f6f50; }
        .btn-findteu:hover { background: #15543c; }
        .btn-findteu:disabled { cursor: not-allowed; opacity: .55; }
        .findteu-modal[hidden] { display: none; }
        .findteu-modal { position: fixed; inset: 0; z-index: 2200; display: flex; align-items: center; justify-content: center; padding: 20px; background: rgba(0,0,0,.72); }
        .findteu-modal-card { width: min(850px, 100%); max-height: 92vh; overflow: hidden; border-radius: 10px; background: #fff; box-shadow: 0 20px 55px rgba(0,0,0,.35); }
        .findteu-modal-header { display: flex; align-items: center; justify-content: space-between; padding: 18px 22px; border-bottom: 1px solid #ddd; }
        .findteu-modal-header h2 { margin: 0; font-size: 22px; }
        .findteu-close { width: 38px; height: 38px; border: 0; border-radius: 50%; background: #eee; color: #333; font-size: 25px; cursor: pointer; }
        .findteu-modal-body { max-height: calc(92vh - 75px); overflow-y: auto; padding: 22px; }
        .findteu-message { padding: 12px 14px; border-radius: 6px; background: #eef6f1; color: #15543c; }
        .findteu-message.error { background: #f8d7da; color: #721c24; }
        .findteu-summary { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; margin: 15px 0 22px; }
        .findteu-summary > div { padding: 13px; border-radius: 7px; background: #f4f6f5; }
        .findteu-summary span { display: block; margin-bottom: 4px; color: #666; font-size: 12px; text-transform: uppercase; }
        .findteu-timeline { display: grid; gap: 10px; margin: 10px 0 22px; }
        .findteu-event { padding: 13px 15px; border-left: 4px solid #1f6f50; border-radius: 6px; background: #eef6f1; }
        .findteu-event.expected { border-left-color: #d4af37; background: #fbf7e8; }
        .findteu-event strong, .findteu-event span { display: block; }
        .findteu-event small { color: #666; }
        .findteu-source { display: inline-block; margin-left: 7px; padding: 2px 7px; border-radius: 999px; background: #d9eee2; color: #15543c; font-size: 11px; font-weight: 700; }
        @media (max-width: 700px) {
            .findteu-modal { padding: 8px; }
            .findteu-summary { grid-template-columns: 1fr; }
            .findteu-modal-body { padding: 16px; }
        }
    </style>
    <script>
        (() => {
            const csrfToken = <?php echo json_encode($csrf_token); ?>;
            const apiBase = <?php echo json_encode(rtrim($api_base, '/')); ?>;
            const modal = document.getElementById('findteuModal');
            const body = document.getElementById('findteuModalBody');
            const create = (tag, className, text) => {
                const node = document.createElement(tag);
                if (className) node.className = className;
                if (text !== undefined) node.textContent = text;
                return node;
            };
            const value = input => input || '—';
            const close = () => { modal.hidden = true; };

            function renderEvents(title, events, expected = false) {
                body.append(create('h3', '', title));
                const timeline = create('div', 'findteu-timeline');
                if (!events.length) timeline.append(create('p', 'findteu-message', expected ? 'No expected milestones were returned.' : 'No completed events are available.'));
                events.forEach(event => {
                    const card = create('div', 'findteu-event' + (expected ? ' expected' : ''));
                    card.append(create('strong', '', expected ? event.event_label : value(event.carrier_status_notes)));
                    card.append(create('span', '', [event.city, expected ? event.country : event.location_country].filter(Boolean).join(', ') || 'Location unavailable'));
                    card.append(create('small', '', expected ? `${event.expected_date}${event.vessel ? ` • ${event.vessel}` : ''}${event.terminal ? ` • ${event.terminal}` : ''}` : `${event.update_date} • ${event.status.replace(/_/g, ' ')}`));
                    timeline.append(card);
                });
                body.append(timeline);
            }

            function render(details) {
                body.replaceChildren();
                if (details.last_sync && details.last_sync.status === 'failed') body.append(create('p', 'findteu-message error', `Last sync failed: ${details.last_sync.error_message}`));
                if (!details.sync || !details.summary) {
                    body.append(create('p', 'findteu-message', 'No successful FindTEU sync is available for this freight.'));
                    return;
                }
                const summary = details.summary;
                const source = create('p', 'findteu-message', `FindTEU • Last synced ${details.sync.completed_at || details.sync.created_at}`);
                source.append(create('span', 'findteu-source', 'Automated source'));
                body.append(source);
                const grid = create('div', 'findteu-summary');
                [['Container', summary.container_number], ['From', `${value(summary.origin?.city)}, ${value(summary.origin?.country)}`], ['To / ETA', `${value(summary.destination?.city)}, ${value(summary.destination?.country)} • ${value(summary.eta_date)}`]].forEach(item => {
                    const cell = create('div');
                    cell.append(create('span', '', item[0]), create('strong', '', item[1]));
                    grid.append(cell);
                });
                body.append(grid);
                renderEvents('Completed Tracking History', details.events || []);
                renderEvents('Expected Milestones', details.expected_events || [], true);
            }

            async function request(url, options) {
                const response = await fetch(url, options);
                const result = await response.json();
                if (!response.ok || !result.success) throw new Error(result.error || 'FindTEU request failed.');
                return result;
            }

            document.querySelectorAll('[data-findteu-details]').forEach(button => button.addEventListener('click', async () => {
                button.disabled = true;
                try {
                    const result = await request(`${apiBase}/findteu_details.php?freight_id=${encodeURIComponent(button.dataset.findteuDetails)}`);
                    render(result.details);
                    modal.hidden = false;
                } catch (error) {
                    alert(error.message);
                } finally {
                    button.disabled = false;
                }
            }));

            document.querySelectorAll('[data-findteu-sync]').forEach(button => button.addEventListener('click', async () => {
                if (!confirm('Syncing will archive and replace the current tracking timeline. Continue?')) return;
                const label = button.textContent;
                button.disabled = true;
                button.textContent = 'Syncing…';
                try {
                    const result = await request(`${apiBase}/sync_findteu.php`, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ freight_id: button.dataset.findteuSync, csrf_token: csrfToken })
                    });
                    render(result.details);
                    modal.hidden = false;
                    document.querySelectorAll(`[data-findteu-details="${button.dataset.findteuSync}"]`).forEach(item => { item.hidden = false; });
                } catch (error) {
                    alert(error.message);
                } finally {
                    button.disabled = false;
                    button.textContent = label;
                }
            }));

            modal.querySelector('.findteu-close').addEventListener('click', close);
            modal.addEventListener('click', event => { if (event.target === modal) close(); });
            document.addEventListener('keydown', event => { if (event.key === 'Escape' && !modal.hidden) close(); });
        })();
    </script>
    <?php
}

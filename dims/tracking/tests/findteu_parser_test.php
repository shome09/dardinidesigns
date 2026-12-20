<?php

require_once __DIR__ . '/../includes/findteu.php';

function expectFindTeu($condition, $message) {
    if (!$condition) throw new RuntimeException($message);
}

$fixture = <<<'HTML'
<div class="table-responsive">
  <div class="hh2_sd_1 container-fluid"><div class="row">
    <div><p>Container:</p><h4>TCLU2669544</h4><h6>Container type: 20'DV</h6></div>
    <div><p>From:</p><h4>Rio De Janeiro, Brazil</h4><h6>2026-10-21</h6></div>
    <div><p>To:</p><h4>Long Beach, United States</h4><h6>2026-12-02</h6></div>
    <div><p>Last status:</p><h4>Rio De Janeiro, Brazil</h4><h6>Loaded on Vessel<br>2026-10-21</h6></div>
  </div></div>
  <div class="modal-body">Updated at: 2026-11-04 09:01 UTC
    <ul class="verti-timeline timeline_map">
      <li class="event-list"><h5>Rio De Janeiro, Brazil</h5></li>
      <li class="event-list"><span>Rio De Janeiro, Brazil<br><small>MSC TERMINAL</small></span><small>Gate out empty by Truck</small><span>2026-10-14</span></li>
      <li class="event-list"><span>Rio De Janeiro, Brazil<br><small>MULTITERMINAIS</small></span><small>Gate in full by Truck</small><span>2026-10-19</span></li>
      <li class="event-list active"><span>Rio De Janeiro, Brazil<br><small>MULTITERMINAIS</small></span><small>Loaded on Vessel <i>MSC BASEL V</i></small><span>2026-10-21</span></li>
      <li class="event-list"><span style="color:#ccc;">Cristobal, Panama<br><small>TIL PANAMA</small></span><small style="color:#ccc;">Arrived by Vessel <i>MSC BASEL V</i></small><span style="color:#ccc;">2026-11-16</span></li>
      <li class="event-list"><span style="color:#ccc;">Rodman, Panama</span><small style="color:#ccc;">Departed by Vessel <i>MSC GAYANE</i></small><span style="color:#ccc;">2026-11-22</span></li>
      <li class="event-list"><span style="color:#ccc;">Long Beach, United States<br><small>PIER T</small></span><small style="color:#ccc;">Arrived by Vessel <i>MSC GAYANE</i></small><span style="color:#ccc;">2026-12-02</span></li>
      <li class="event-list"><h5>Long Beach, United States</h5></li>
    </ul>
  </div>
</div>
HTML;

$tracking = parseFindTeuTrackingHtml($fixture, 'TCLU2669544');
expectFindTeu($tracking['container_number'] === 'TCLU2669544', 'Container number was not parsed.');
expectFindTeu($tracking['origin']['city'] === 'Rio De Janeiro' && $tracking['origin']['country'] === 'Brazil', 'Origin was not parsed.');
expectFindTeu($tracking['destination']['city'] === 'Long Beach' && $tracking['destination']['country'] === 'United States', 'Destination was not parsed.');
expectFindTeu($tracking['eta_date'] === '2026-12-02', 'ETA was not parsed.');
expectFindTeu(count($tracking['actual_events']) === 3, 'Completed event count is incorrect.');
expectFindTeu(count($tracking['expected_events']) === 3, 'Expected event count is incorrect.');
expectFindTeu(array_column($tracking['actual_events'], 'status') === ['AT_ORIGIN', 'PORT', 'IN_TRANSIT'], 'Completed statuses are incorrect.');
expectFindTeu(array_column($tracking['expected_events'], 'event_date') === ['2026-11-16', '2026-11-22', '2026-12-02'], 'Expected dates are incorrect.');

try {
    parseFindTeuTrackingHtml($fixture, 'ABCU1234567');
    throw new RuntimeException('Mismatched container was accepted.');
} catch (RuntimeException $error) {
    expectFindTeu($error->getMessage() === 'FindTEU returned tracking for a different container.', 'Unexpected mismatch error.');
}

echo "FindTEU parser tests passed.\n";

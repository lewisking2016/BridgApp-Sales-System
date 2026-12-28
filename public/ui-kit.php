<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/ui.php';

$demoTerritories = [
    ['id' => 1, 'name' => 'CBD & Kamukunji'],
    ['id' => 2, 'name' => 'Westlands'],
    ['id' => 3, 'name' => 'Eastlands'],
];
$demoLeads = [
    ['id' => 101, 'business_name' => 'Mali Safi Minimart', 'phone' => '0712 345 678', 'territory_id' => 1, 'status' => 'proposal_sent'],
    ['id' => 102, 'business_name' => 'Kijiji Duka', 'phone' => '0722 981 200', 'territory_id' => 3, 'status' => 'contacted'],
    ['id' => 103, 'business_name' => 'Uzuri Pharmacy', 'phone' => '0701 442 118', 'territory_id' => 2, 'status' => 'demo_booked'],
    ['id' => 104, 'business_name' => 'Mwangaza Hardware', 'phone' => '0733 510 902', 'territory_id' => 1, 'status' => 'won'],
];
$demoUsers = [
    ['id' => 1, 'name' => 'Faith Wanjiku', 'role' => 'rep', 'territory_id' => 1],
    ['id' => 2, 'name' => 'Brian Ochieng', 'role' => 'rep', 'territory_id' => 2],
    ['id' => 3, 'name' => 'Amina Hassan', 'role' => 'rep', 'territory_id' => 3],
    ['id' => 4, 'name' => 'Lewis Mwangi', 'role' => 'admin', 'territory_id' => 1],
];

ui_shell_start([
    'title'     => 'Team Overview (UI Clone)',
    'active'    => 'dashboard',
    'role'      => 'admin',
    'user_name' => 'Lewis Mwangi',
]);

ui_page_header(
    'Team Overview',
    'Cloned @mandela/ui Green Ledger layout re-branded with BridgApp Limited colors and logo.',
    'BridgApp CRM / Admin / UI Showcase',
    ui_button_link('Log Visit', '#picker', 'secondary', 'md', 'visit')
    . ui_button('Clock In', 'vivid', 'md', 'button', 'clock')
);
?>

<div class="ba-duty-banner rise rise-1">
  <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
    <?= ui_status_pill('ok', 'On duty') ?>
    <span style="font-size:13.5px;color:var(--ink-900);">3 of 4 reps clocked in · Expected finish <strong class="ba-tabular">15:27 EAT</strong></span>
  </div>
  <?= ui_button('Assign Task', 'primary', 'sm', 'button', 'plus') ?>
</div>

<div class="ba-kpi-grid rise rise-1" style="margin-bottom:16px;">
  <?= ui_kpi_card([
      'label' => 'Active MRR',
      'value' => format_kes_cents(48500000),
      'note'  => '34 active paying accounts',
      'icon'  => 'accounts',
      'mode'  => 'ink',
      'delta' => ['text' => '+14% vs last month', 'tone' => 'ok'],
  ]) ?>
  <?= ui_kpi_card([
      'label' => 'Visits Today',
      'value' => '38 / 45',
      'note'  => '84% of team daily target',
      'icon'  => 'visit',
      'mode'  => 'default',
      'meter' => ['value' => 84, 'ok' => true],
  ]) ?>
  <?= ui_kpi_card([
      'label' => 'Calls Logged',
      'value' => '62',
      'note'  => '19 decision-makers reached',
      'icon'  => 'call',
      'delta' => ['text' => '11 demos booked', 'tone' => 'neutral'],
  ]) ?>
  <?= ui_kpi_card([
      'label' => 'Integrity Flags',
      'value' => '2',
      'note'  => '1 unverified GPS · 1 too short',
      'icon'  => 'shield',
      'tone'  => 'warn',
      'delta' => ['text' => 'Needs review', 'tone' => 'warn'],
  ]) ?>
</div>

<div class="ba-grid-main rise rise-2" style="margin-bottom:16px;">
  <?php ui_card_open(); ?>
    <?php ui_card_head('Pipeline by stage', 'Live lead distribution across territories'); ?>
    <?= ui_funnel_bars([
        ['label' => 'New',           'count' => 44],
        ['label' => 'Contacted',     'count' => 31],
        ['label' => 'Demo booked',   'count' => 14],
        ['label' => 'Demo done',     'count' => 11],
        ['label' => 'Proposal sent', 'count' => 8],
        ['label' => 'Negotiation',   'count' => 5],
        ['label' => 'Won',           'count' => 12],
    ]) ?>
  <?php ui_card_close(); ?>

  <?php ui_card_open(); ?>
    <?php ui_card_head('Team diligence score', 'Average weekly score across active reps'); ?>
    <?= ui_radial_gauge(82, 'Weekly team diligence') ?>
    <div style="margin-top:18px;border-top:1px solid var(--border);padding-top:14px;">
      <p class="ba-microlabel" style="margin-bottom:8px;">7-day team visits</p>
      <?= ui_sparkline_strip([
          ['label' => 'Mon', 'value' => 36],
          ['label' => 'Tue', 'value' => 41],
          ['label' => 'Wed', 'value' => 39],
          ['label' => 'Thu', 'value' => 44],
          ['label' => 'Fri', 'value' => 38],
      ]) ?>
    </div>
  <?php ui_card_close(); ?>
</div>

<div class="ba-grid-2 rise rise-3" style="margin-bottom:16px;">
  <?php ui_card_open(); ?>
    <?php ui_card_head('Today\'s field route', 'Verified GPS vs unverified shop visits'); ?>
    <?= ui_route_strip([
        ['business' => 'Mali Safi Minimart', 'meta' => 'Faith Wanjiku · Verified (42m)', 'time' => '09:14', 'status' => 'verified'],
        ['business' => 'Uzuri Pharmacy',     'meta' => 'Brian Ochieng · Verified (18m)', 'time' => '10:02', 'status' => 'verified'],
        ['business' => 'Kijiji Duka',        'meta' => 'Amina Hassan · Unverified (410m)', 'time' => '11:20', 'status' => 'unverified'],
        ['business' => 'Mwangaza Hardware',  'meta' => 'Faith Wanjiku · Scheduled', 'time' => '13:30', 'status' => 'pending'],
    ]) ?>
  <?php ui_card_close(); ?>

  <?php ui_card_open(); ?>
    <?php ui_card_head('Rep leaderboard', 'Weekly points from verified activities'); ?>
    <?= ui_standings_bars([
        ['label' => 'Faith Wanjiku', 'value' => 420],
        ['label' => 'Brian Ochieng', 'value' => 355],
        ['label' => 'Amina Hassan',  'value' => 290],
    ]) ?>
    <div style="margin-top:18px;border-top:1px solid var(--border);padding-top:14px;">
      <p class="ba-microlabel" style="margin-bottom:8px;">Attendance heatmap</p>
      <?= ui_weekday_heatmap(
          ['M', 'T', 'W', 'T', 'F'],
          [
              ['name' => 'Faith W.', 'marks' => ['present', 'present', 'present', 'present', 'present']],
              ['name' => 'Brian O.', 'marks' => ['present', 'present', 'leave',   'present', 'present']],
              ['name' => 'Amina H.', 'marks' => ['present', 'absent',  'present', 'present', 'present']],
          ]
      ) ?>
    </div>
  <?php ui_card_close(); ?>
</div>

<div class="rise rise-4" style="margin-bottom:16px;">
  <?php ui_card_open(); ?>
    <?php ui_card_head('Recent active accounts', 'Use the top Cards / List toggle to switch density'); ?>
    <div class="ba-table-wrap">
      <table class="ba-table">
        <thead>
          <tr>
            <th>Business</th>
            <th>Plan</th>
            <th>Owner</th>
            <th>Monthly fee</th>
            <th>Status</th>
            <th>Renewal</th>
          </tr>
        </thead>
        <tbody>
          <tr>
            <td><strong>Mwangaza Hardware</strong></td>
            <td>Pro</td>
            <td>Faith Wanjiku</td>
            <td class="ba-tabular"><?= e(format_kes_cents(1500000)) ?></td>
            <td><?= ui_status_pill('ok', 'Active') ?></td>
            <td class="ba-tabular">2027-01-12</td>
          </tr>
          <tr>
            <td><strong>Mali Safi Minimart</strong></td>
            <td>Ultimate</td>
            <td>Brian Ochieng</td>
            <td class="ba-tabular"><?= e(format_kes_cents(3500000)) ?></td>
            <td><?= ui_status_pill('warn', 'Renewal due') ?></td>
            <td class="ba-tabular">2027-01-04</td>
          </tr>
          <tr>
            <td><strong>Greenleaf Chemist</strong></td>
            <td>Basic</td>
            <td>Amina Hassan</td>
            <td class="ba-tabular"><?= e(format_kes_cents(750000)) ?></td>
            <td><?= ui_status_pill('danger', 'Past due') ?></td>
            <td class="ba-tabular">2026-12-21</td>
          </tr>
        </tbody>
      </table>
    </div>
  <?php ui_card_close(); ?>
</div>

<div id="picker" class="ba-grid-2 rise rise-4">
  <?php ui_card_open(); ?>
    <?php ui_card_head('Shared Lead Picker', 'Filter by territory, stage, or phone search'); ?>
    <?= ui_filtered_lead_select('lead_id', $demoLeads, $demoTerritories) ?>
  <?php ui_card_close(); ?>

  <?php ui_card_open(); ?>
    <?php ui_card_head('Shared Team Picker', 'Filter by role and territory'); ?>
    <?= ui_filtered_rep_select('user_id', $demoUsers, $demoTerritories) ?>
  <?php ui_card_close(); ?>
</div>

<?php ui_shell_end(); ?>

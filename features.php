<?php
$page_title = 'Features | SpendWise';
require 'includes/public_header.php';

$groups = [
  ['bi-cash-coin', 'Income Management', [
      'Add, edit and delete income records',
      'Organise income by source and category',
      'Filter income by date range',
  ]],
  ['bi-receipt', 'Expense Management', [
      'Record daily expenses with description, amount and date',
      'Search and filter your full expense history',
      'Create your own income and expense categories',
      'Automatic category suggestions while you type',
  ]],
  ['bi-pie-chart', 'Budget Management', [
      'Create monthly budgets with category limits',
      'Track how much of each budget is used',
      'Get a warning before you overspend and an alert at 100% of a budget',
  ]],
  ['bi-bullseye', 'Savings Goals', [
      'Set a target amount and a deadline',
      'Record contributions and see your progress',
      'Know how much to save each month to finish on time',
  ]],
  ['bi-speedometer2', 'Dashboard and Reports', [
      'Total income, total expenses and current balance',
      'Category-wise charts and monthly summaries',
      'Weekly and monthly financial reports, with one-page PDF summaries',
  ]],
  ['bi-shield-lock', 'Security and Privacy', [
      'Passwords are stored securely using hashing',
      'Your financial records are private to your account',
      'Administrators cannot view your personal records',
  ]],
];
?>

<section class="page-hero">
  <div class="container">
    <h1 class="fw-bold mb-2">Features</h1>
    <p class="mb-0 text-white-50">Everything SpendWise offers to help you manage your finances.</p>
  </div>
</section>

<section class="py-5">
  <div class="container">
    <div class="row g-4">
      <?php foreach ($groups as $g): ?>
        <div class="col-md-6">
          <div class="card feature-card h-100">
            <div class="card-body p-4">
              <div class="d-flex align-items-center mb-3">
                <div class="feature-icon me-3"><i class="bi <?= $g[0] ?>"></i></div>
                <h5 class="mb-0"><?= $g[1] ?></h5>
              </div>
              <ul class="list-unstyled mb-0">
                <?php foreach ($g[2] as $item): ?>
                  <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i><?= $item ?></li>
                <?php endforeach; ?>
              </ul>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>

    <!-- AI section -->
    <div class="card border-0 shadow-sm mt-5" style="border-radius:1rem" id="ai">
      <div class="card-body p-4 p-md-5">
        <div class="text-center mb-4">
          <span class="badge text-bg-success mb-2"><i class="bi bi-stars"></i> Intelligent features</span>
          <h3 class="section-title">Powered by Machine Learning</h3>
        </div>
        <div class="row g-4 text-center">
          <div class="col-md-4">
            <i class="bi bi-tags fs-1 text-success"></i>
            <h6 class="mt-2">Automatic Categorization</h6>
            <p class="text-muted small mb-0">Type what you bought, and SpendWise suggests the right category. You can always correct it.</p>
          </div>
          <div class="col-md-4">
            <i class="bi bi-graph-up-arrow fs-1 text-success"></i>
            <h6 class="mt-2">Expense Prediction</h6>
            <p class="text-muted small mb-0">Estimates your spending for the coming month based on your history.</p>
          </div>
          <div class="col-md-4">
            <i class="bi bi-lightbulb fs-1 text-success"></i>
            <h6 class="mt-2">Spending Insights</h6>
            <p class="text-muted small mb-0">Personalised tips about your spending patterns and budget risks.</p>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<?php if (!$logged_in): ?>
<section class="cta-band py-5">
  <div class="container text-center">
    <h3 class="mb-3">Start using SpendWise today</h3>
    <?php if ($reg_open): ?><a href="<?= BASE_URL ?>/auth/register.php" class="btn btn-light btn-lg px-4">Create Free Account</a><?php endif; ?>
  </div>
</section>
<?php endif; ?>

<?php require 'includes/public_footer.php'; ?>
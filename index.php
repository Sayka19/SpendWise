<?php
$page_title = 'SpendWise | Smart Personal Finance Manager';
require 'includes/public_header.php';
?>

<!-- Hero -->
<section class="hero">
  <div class="container">
    <div class="row align-items-center g-5">
      <div class="col-lg-6">
        <span class="hero-badge"><i class="bi bi-stars"></i> AI-powered finance tracker for Bangladesh</span>
        <h1 class="mb-3">Know where <span class="gradient-text">every taka</span> goes.</h1>
        <p class="lead mb-4">
          Track income and expenses, set smart budgets, reach your savings goals,
          and get AI insights about your spending, all in one place.
        </p>
        <?php if ($logged_in): ?>
          <a href="<?= $dash_url ?>" class="btn btn-accent btn-lg px-4">Go to Dashboard <i class="bi bi-arrow-right"></i></a>
        <?php else: ?>
          <?php if ($reg_open): ?><a href="<?= BASE_URL ?>/auth/register.php" class="btn btn-accent btn-lg px-4 me-2">Get Started Free <i class="bi bi-arrow-right"></i></a><?php endif; ?>
          <a href="<?= BASE_URL ?>/auth/login.php" class="btn btn-outline-light btn-lg px-4">Login</a>
        <?php endif; ?>
        <div class="hero-points">
          <span><i class="bi bi-check-circle-fill"></i>Free to use</span>
          <span><i class="bi bi-check-circle-fill"></i>Amounts in ৳ BDT</span>
          <span><i class="bi bi-check-circle-fill"></i>Your records stay private</span>
        </div>
      </div>

      <div class="col-lg-6">
        <div class="mock-wrap">
          <div class="float-chip chip-1">
            <i class="bi bi-stars text-success me-1"></i> AI suggested: <strong>Transport</strong>
          </div>
          <div class="mock-card">
            <div class="d-flex justify-content-between align-items-center mb-3">
              <strong>Your month at a glance</strong>
              <span class="badge text-bg-light border">Sample</span>
            </div>
            <div class="row g-2 mb-3">
              <div class="col-4"><div class="mini"><div class="small text-muted">Income</div><div class="fw-semibold text-success">৳ 68,500</div></div></div>
              <div class="col-4"><div class="mini"><div class="small text-muted">Expenses</div><div class="fw-semibold text-danger">৳ 24,300</div></div></div>
              <div class="col-4"><div class="mini"><div class="small text-muted">Balance</div><div class="fw-semibold">৳ 44,200</div></div></div>
            </div>
            <div class="small d-flex justify-content-between"><span>Food budget</span><span class="text-warning fw-semibold">82%</span></div>
            <div class="progress mb-3" style="height:8px"><div class="progress-bar bg-warning" style="width:82%"></div></div>
            <div class="small d-flex justify-content-between"><span>Emergency fund</span><span class="text-success fw-semibold">45%</span></div>
            <div class="progress mb-3" style="height:8px"><div class="progress-bar bg-success" style="width:45%"></div></div>
            <div class="alert alert-success py-2 small mb-0">
              <i class="bi bi-graph-up-arrow"></i> You are on track to spend about ৳ 31,000 this month.
            </div>
          </div>
          <div class="float-chip chip-2">
            <i class="bi bi-bell-fill text-warning me-1"></i> Food budget reached 80%
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- Stats strip -->
<section class="stats-strip">
  <div class="container">
    <div class="stats-box">
      <div class="row text-center g-3">
        <div class="col-6 col-md-3"><div class="stat-num">6+</div><div class="small text-muted">Finance tools</div></div>
        <div class="col-6 col-md-3"><div class="stat-num">3</div><div class="small text-muted">AI features</div></div>
        <div class="col-6 col-md-3"><div class="stat-num">৳</div><div class="small text-muted">Built for BDT</div></div>
        <div class="col-6 col-md-3"><div class="stat-num">EN + বাংলা</div><div class="small text-muted">Understands both</div></div>
      </div>
    </div>
  </div>
</section>

<!-- Features -->
<section class="py-5 mt-4">
  <div class="container">
    <div class="text-center mb-5">
      <div class="section-kicker mb-2">Features</div>
      <h2 class="section-title">Everything you need to manage your money</h2>
      <p class="text-muted">Simple tools that help you understand where your money goes.</p>
    </div>
    <div class="row g-4">
      <?php
      $features = [
        ['bi-cash-coin',  'Income Tracking',    'Record salary, freelance and business income and filter it by date or source.'],
        ['bi-receipt',    'Expense Tracking',   'Log daily spending in seconds and search or filter your full history.'],
        ['bi-pie-chart',  'Monthly Budgets',    'Set limits per category and get a warning before you overspend and an alert when you reach 100%.'],
        ['bi-bullseye',   'Savings Goals',      'Set a target and a deadline, add money over time and watch your progress.'],
        ['bi-graph-up',   'Reports and Charts', 'See clear dashboards and weekly or monthly reports of your finances.'],
        ['bi-stars',      'AI Insights',        'Automatic category suggestions, monthly spending prediction and smart tips.'],
      ];
      foreach ($features as $f): ?>
        <div class="col-md-6 col-lg-4">
          <div class="card feature-card h-100">
            <div class="card-body p-4">
              <div class="feature-icon mb-3"><i class="bi <?= $f[0] ?>"></i></div>
              <h5><?= $f[1] ?></h5>
              <p class="text-muted mb-0"><?= $f[2] ?></p>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
    <div class="text-center mt-4">
      <a href="<?= BASE_URL ?>/features.php" class="btn btn-outline-success">See all features <i class="bi bi-arrow-right"></i></a>
    </div>
  </div>
</section>

<!-- How it works -->
<section class="py-5" style="background:#f4faf7">
  <div class="container">
    <div class="text-center mb-5">
      <div class="section-kicker mb-2">How it works</div>
      <h2 class="section-title">Get started in three easy steps</h2>
    </div>
    <div class="row g-4 text-center">
      <div class="col-md-4">
        <div class="step-number">1</div>
        <h5>Create your account</h5>
        <p class="text-muted">Register with your email. It takes less than a minute.</p>
      </div>
      <div class="col-md-4">
        <div class="step-number">2</div>
        <h5>Add your money activity</h5>
        <p class="text-muted">Record income and expenses. The AI suggests the category for you.</p>
      </div>
      <div class="col-md-4">
        <div class="step-number">3</div>
        <h5>Understand and improve</h5>
        <p class="text-muted">Check your dashboard, stay within budget and reach your goals.</p>
      </div>
    </div>
  </div>
</section>

<?php if (!$logged_in): ?>
<section class="cta-band py-5">
  <div class="container text-center">
    <h2 class="mb-2">Ready to manage your money smarter?</h2>
    <p class="mb-4 text-white-50">Create your free SpendWise account today.</p>
    <?php if ($reg_open): ?><a href="<?= BASE_URL ?>/auth/register.php" class="btn btn-accent btn-lg px-4">Create Free Account</a><?php endif; ?>
  </div>
</section>
<?php endif; ?>

<?php require 'includes/public_footer.php'; ?>
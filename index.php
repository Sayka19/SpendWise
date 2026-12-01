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
          <span><i class="bi bi-check-circle-fill"></i><a href="<?= BASE_URL ?>/privacy.php">Your records stay private</a></span>
        </div>
      </div>

      <div class="col-lg-6">
        <div class="mock-wrap" aria-hidden="true">
          <div class="float-chip chip-1">
            <i class="bi bi-stars text-success me-1"></i> AI suggested: <strong id="demoSuggestion">Transport</strong>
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
            <div class="typing-demo mb-3"><i class="bi bi-receipt"></i><span id="demoText">uber ride to office</span><span class="demo-caret"></span></div>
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
        <div class="col-6 col-md-3"><div class="stat-num">80% + 100%</div><div class="small text-muted">Budget alerts before you overspend</div></div>
        <div class="col-6 col-md-3"><div class="stat-num">Forecast</div><div class="small text-muted">Next-month spending estimate</div></div>
        <div class="col-6 col-md-3"><div class="stat-num">৳ BDT</div><div class="small text-muted">Built for Bangladeshi Taka</div></div>
        <div class="col-6 col-md-3"><div class="stat-num">বাংলা</div><div class="small text-muted">Understands Bangla descriptions</div></div>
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
        ['bi-chat-dots',  'Ask SpendWise',      'Ask questions about your own money in English or Bangla. The assistant can read your figures but never change them.'],
        ['bi-shield-lock','Secure Account',     'Strong password rules, hashed passwords, sign-in lockouts and password reset by e-mailed code.'],
      ];
      foreach ($features as $f): ?>
        <div class="col-md-6 col-lg-3">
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
        <div class="mini-screen" aria-hidden="true">
          <div class="ms-field"><span class="ms-label">Full name</span><span class="ms-input">Anaya</span></div>
          <div class="ms-field"><span class="ms-label">Email</span><span class="ms-input">anaya@gmail.com</span></div>
          <div class="ms-field"><span class="ms-label">Password</span><span class="ms-input">&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;</span></div>
          <div class="ms-button">Create account</div>
        </div>
      </div>
      <div class="col-md-4">
        <div class="step-number">2</div>
        <h5>Add your money activity</h5>
        <p class="text-muted">Record income and expenses. The AI suggests the category for you. <a href="<?= BASE_URL ?>/features.php#ai" class="step-link">See how it works</a></p>
        <div class="mini-screen" aria-hidden="true">
          <div class="ms-row"><i class="bi bi-receipt"></i><span>uber ride to office</span></div>
          <div class="ms-row ms-suggest"><i class="bi bi-stars"></i><span>Suggested: <strong>Transport</strong></span></div>
          <div class="ms-row ms-amount"><span>Amount</span><strong>&#2547; 250</strong></div>
          <div class="ms-button">Save expense</div>
        </div>
      </div>
      <div class="col-md-4">
        <div class="step-number">3</div>
        <h5>Understand and improve</h5>
        <p class="text-muted">Check your dashboard, stay within budget and reach your goals.</p>
        <div class="mini-screen" aria-hidden="true">
          <div class="ms-bars"><span style="height:78%"></span><span class="red" style="height:46%"></span><span style="height:90%"></span><span class="red" style="height:52%"></span><span style="height:82%"></span><span class="red" style="height:40%"></span></div>
          <div class="small d-flex justify-content-between"><span>Food budget</span><span class="text-warning fw-semibold">82%</span></div>
          <div class="progress mb-2" style="height:6px"><div class="progress-bar bg-warning" style="width:82%"></div></div>
          <div class="small d-flex justify-content-between"><span>Emergency fund</span><span class="text-success fw-semibold">45%</span></div>
          <div class="progress" style="height:6px"><div class="progress-bar bg-success" style="width:45%"></div></div>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- Privacy -->
<section class="py-5">
  <div class="container">
    <div class="text-center mb-5">
      <div class="section-kicker mb-2">Privacy</div>
      <h2 class="section-title">Your money data stays yours</h2>
      <p class="text-muted">Finance is personal. SpendWise is built so that you stay in control.</p>
    </div>
    <div class="row g-4">
      <?php
      $privacy = [
        ['bi-hdd-network', 'Runs on your own server', 'SpendWise is installed on a server you control, so your records are not kept by a third-party finance company.'],
        ['bi-eye-slash',   'Admins cannot see your records', 'Administrators can manage accounts and see usage counts, but the system gives them no way to open your income, expenses or budgets.'],
        ['bi-download',    'Download or delete any time', 'Export everything as a file, or permanently delete your account and all of its data whenever you like.'],
      ];
      foreach ($privacy as $p): ?>
        <div class="col-md-4">
          <div class="card feature-card h-100">
            <div class="card-body p-4">
              <div class="feature-icon mb-3"><i class="bi <?= $p[0] ?>"></i></div>
              <h5><?= $p[1] ?></h5>
              <p class="text-muted mb-0"><?= $p[2] ?></p>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
    <p class="text-center text-muted small mt-4 mb-2">AI suggestions and forecasts are calculated on the server. The optional chat assistant sends small summaries to an outside AI service only after you agree.</p>
    <div class="text-center">
      <a href="<?= BASE_URL ?>/privacy.php" class="btn btn-outline-success">Read the Privacy Policy <i class="bi bi-arrow-right"></i></a>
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

<script src="<?= asset_url('js/home.js') ?>"></script>
<?php require 'includes/public_footer.php'; ?>
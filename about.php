<?php
$page_title = 'About | SpendWise';
require 'includes/public_header.php';
?>

<section class="page-hero">
  <div class="container">
    <h1 class="fw-bold mb-2">About SpendWise</h1>
    <p class="mb-0 text-white-50">Learn what SpendWise is and who it is for.</p>
  </div>
</section>

<section class="py-5">
  <div class="container">
    <div class="row g-5">
      <div class="col-lg-7">
        <h3 class="section-title mb-3">What is SpendWise?</h3>
        <p>
          SpendWise is a web-based personal finance manager that helps individuals record their
          income and expenses, plan monthly budgets and save towards their goals. It uses
          Bangladeshi Taka (৳) as its main currency.
        </p>
        <p>
          Many people lose track of where their money goes. SpendWise gives you one simple place
          to see your whole financial picture, and its machine learning features make daily
          tracking faster and smarter.
        </p>

        <h3 class="section-title mt-5 mb-3">Who is it for?</h3>
        <ul class="list-unstyled">
          <li class="mb-2"><i class="bi bi-mortarboard text-success me-2"></i>Students managing a monthly allowance</li>
          <li class="mb-2"><i class="bi bi-briefcase text-success me-2"></i>Job holders tracking salary and bills</li>
          <li class="mb-2"><i class="bi bi-laptop text-success me-2"></i>Freelancers with irregular income</li>
          <li class="mb-2"><i class="bi bi-house text-success me-2"></i>Anyone who wants to save more and spend wisely</li>
        </ul>
      </div>

      <div class="col-lg-5">
        <div class="card feature-card">
          <div class="card-body p-4">
            <h5 class="mb-3"><i class="bi bi-shield-check text-success me-2"></i>Your privacy matters</h5>
            <p class="text-muted mb-2">Your financial records belong to you.</p>
            <ul class="small text-muted mb-0">
              <li class="mb-1">Passwords are stored in hashed form, never as plain text.</li>
              <li class="mb-1">Administrators manage the system but cannot view your personal income or expenses.</li>
              <li>Machine learning statistics shown to administrators are aggregated and contain no private records.</li>
            </ul>
          </div>
        </div>
      </div>
    </div>

    <!-- FAQ -->
    <h3 class="section-title mt-5 mb-3">Frequently asked questions</h3>
    <div class="accordion" id="faq">
      <?php
      $faqs = [
        ['Is SpendWise free to use?', 'Yes. Creating an account and using all the features is free.'],
        ['Which currency does it use?', 'All amounts are shown in Bangladeshi Taka (৳).'],
        ['Do I need to register to see the features?', 'No. You can browse the Home, Features and About pages without an account. You need an account to record and track your finances.'],
        ['How does the automatic category suggestion work?', 'When you type an expense description, SpendWise suggests a category. You can accept it or choose a different one before saving.'],
        ['Can other people see my data?', 'No. Your records are visible only to you after you log in. Administrators cannot open your personal financial records.'],
        ['I forgot my password. What should I do?', 'On the log in page choose "Forgot your password?", enter your email and we will send you a 6-digit code. Enter the code with a new password to get back in. If you remember your current password, you can also change it from My Profile after logging in.'],
      ];
      foreach ($faqs as $i => $f): ?>
        <div class="accordion-item">
          <h2 class="accordion-header">
            <button class="accordion-button <?= $i ? 'collapsed' : '' ?>" type="button"
                    data-bs-toggle="collapse" data-bs-target="#faq<?= $i ?>">
              <?= e($f[0]) ?>
            </button>
          </h2>
          <div id="faq<?= $i ?>" class="accordion-collapse collapse <?= $i ? '' : 'show' ?>" data-bs-parent="#faq">
            <div class="accordion-body text-muted"><?= e($f[1]) ?></div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<?php if (!$logged_in): ?>
<section class="cta-band py-5">
  <div class="container text-center">
    <h3 class="mb-3">Ready to get started?</h3>
    <?php if ($reg_open): ?><a href="<?= BASE_URL ?>/auth/register.php" class="btn btn-light btn-lg px-4 me-2">Create Free Account</a><?php endif; ?>
    <a href="<?= BASE_URL ?>/auth/login.php" class="btn btn-outline-light btn-lg px-4">Login</a>
  </div>
</section>
<?php endif; ?>

<?php require 'includes/public_footer.php'; ?>
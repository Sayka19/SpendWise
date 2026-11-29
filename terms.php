<?php
$page_title = 'Terms of Use | SpendWise';
require 'includes/public_header.php';
$updated = '27 November 2026';
$contact = CONTACT_EMAIL;   // set in config/app.php
?>
<section class="page-hero"><div class="container">
  <h1 class="fw-bold mb-2">Terms of Use</h1>
  <p class="mb-0 text-white-50">Last updated <?= e($updated) ?></p>
</div></section>

<section class="py-5"><div class="container legal-doc">
  <h2 class="h4">1. The service</h2>
  <p>SpendWise is a personal finance tool for recording income and expenses, setting budgets and savings goals, and viewing reports and AI-based suggestions, with amounts in Bangladeshi Taka (BDT). By creating an account you agree to these terms and to the <a href="<?= BASE_URL ?>/privacy.php">Privacy Policy</a>.</p>

  <h2 class="h4 mt-4">2. Not financial advice</h2>
  <p>SpendWise provides tools and estimates only. Category suggestions, spending forecasts and insights are generated automatically, can be wrong, and are <strong>not financial, investment, tax or legal advice</strong>. You are responsible for your own financial decisions and for checking that the data you enter is correct. SpendWise does not hold or move money and is not connected to your bank.</p>

  <h2 class="h4 mt-4">3. Your account</h2>
  <ul>
    <li>Give accurate information and keep your password secret. You are responsible for activity under your account.</li>
    <li>Tell us promptly if you think someone else has accessed your account.</li>
    <li>An account may be deactivated by an administrator if these terms are broken or the service is misused.</li>
  </ul>

  <h2 class="h4 mt-4">4. Acceptable use</h2>
  <p>Do not try to access other users' data, disrupt or overload the service, probe it for weaknesses without permission, upload unlawful content, or use automated tools to create accounts or send requests in bulk.</p>

  <h2 class="h4 mt-4">5. Your data</h2>
  <p>Your records belong to you. You can download or delete them at any time from your profile. We use them only to provide the service, as described in the Privacy Policy.</p>

  <h2 class="h4 mt-4">6. Availability and changes</h2>
  <p>We work to keep SpendWise available and accurate, but it is provided &ldquo;as is&rdquo; without guarantees of uninterrupted or error-free operation. Features may change. Keep your own copies of anything important by using the export and report functions.</p>

  <h2 class="h4 mt-4">7. Liability</h2>
  <p>To the extent the law allows, SpendWise and its authors are not liable for losses that result from use of, or inability to use, the service, including decisions made using its reports, forecasts or suggestions.</p>

  <h2 class="h4 mt-4">8. Governing law and contact</h2>
  <p>These terms are governed by the laws of Bangladesh. We may update them and will change the date above when we do. Questions: <a href="mailto:<?= e($contact) ?>"><?= e($contact) ?></a>.</p>
</div></section>
<?php require 'includes/public_footer.php'; ?>

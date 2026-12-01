<?php
$page_title = 'Privacy Policy | SpendWise';
require 'includes/public_header.php';
$updated = '27 November 2026';
$contact = CONTACT_EMAIL;   // set in config/app.php
?>
<section class="page-hero"><div class="container">
  <h1 class="fw-bold mb-2">Privacy Policy</h1>
  <p class="mb-0 text-white-50">Last updated <?= e($updated) ?></p>
</div></section>

<section class="py-5"><div class="container legal-doc">
  <p class="lead">SpendWise helps you manage your own money. Your financial records are private to you. This page explains exactly what we store and why.</p>

  <h2 class="h4 mt-4">What we store</h2>
  <ul>
    <li><strong>Account details:</strong> your name and email address. Your password is stored only as a one-way hash, so nobody (including administrators) can read it.</li>
    <li><strong>Financial records you enter:</strong> income, expenses (with their descriptions), budgets, savings goals and contributions, and any categories you create.</li>
    <li><strong>Notifications</strong> generated for you, such as budget warnings and savings progress.</li>
    <li><strong>Security data:</strong> the time of your last login, and failed login attempts (the email typed and the IP address), which are deleted automatically after 24 hours.</li>
  </ul>

  <h2 class="h4 mt-4">How the AI features use your data</h2>
  <ul>
    <li>Category suggestions, spending forecasts and insights are calculated on SpendWise's own server. Your descriptions and amounts are <strong>not sent to any outside AI service</strong> by those features.</li>
    <li><strong>Ask SpendWise (optional chat assistant):</strong> only if you turn it on, your question and a small summary of the figures needed to answer it (such as category totals, budget percentages, goal progress and, when you ask about specific purchases, a few recent expense descriptions) are sent to <strong>Groq</strong>, an outside AI provider, which generates the reply. Your name, e-mail address and account details are never sent. SpendWise does not store your chats. Groq handles the data under its own terms and privacy policy. You can turn the assistant off at any time on its page, and the administrator can disable it for everyone.</li>
    <li>To measure how well suggestions work, we record the category the model suggested, the category you finally chose and the model's confidence. <strong>The description is not stored in this record.</strong></li>
    <li>When adding an expense, you may optionally allow its description and selected system category to be considered for future shared model training. This links the feedback to the expense without copying its description. No training from these records is currently enabled. Editing or deleting the expense removes eligibility for future training. The choice does not affect ordinary use of SpendWise.</li>
    <li>Forecasts and insights use only your own records. They are estimates and not financial advice.</li>
  </ul>

  <h2 class="h4 mt-4">Who can see your data</h2>
  <ul>
    <li>Only you can see your financial records.</li>
    <li>Administrators can see the list of accounts (name, email, status) and aggregate statistics such as counts. They cannot open your income, expenses, budgets or goals.</li>
    <li>We do not sell your data, share it with advertisers, or use analytics or tracking services.</li>
    <li>We may disclose information only if the law requires it.</li>
  </ul>

  <h2 class="h4 mt-4">Cookies and third parties</h2>
  <p>SpendWise uses a single cookie that keeps you signed in (it expires when you close the browser, and after 30 minutes without activity). There are no advertising or analytics cookies. Fonts, icons and scripts are served by SpendWise itself, so your browser does not contact other companies when you use the site. The one exception is password-reset e-mail: if you ask for a reset, your e-mail address and a one-time code are sent through Google's mail servers (Gmail) to reach your inbox.</p>

  <h2 class="h4 mt-4">Your choices</h2>
  <ul>
    <li><strong>Access and download:</strong> in <em>My Profile &rarr; Your data</em> you can download everything we hold about you as a file.</li>
    <li><strong>Correct:</strong> you can edit your records and your profile at any time.</li>
    <li><strong>Delete:</strong> in the same place you can permanently delete your account. This removes your profile and all your records. Anonymous model statistics (without your identity) may remain.</li>
  </ul>

  <h2 class="h4 mt-4">Security</h2>
  <p>We protect your account with password hashing, request verification tokens, automatic sign-out after inactivity, limits on repeated failed logins and restricted access for administrators. No system can be completely secure, so please use a strong, unique password.</p>

  <h2 class="h4 mt-4">Children</h2>
  <p>SpendWise is not directed at children. If you believe a child has created an account, contact us and we will remove it.</p>

  <h2 class="h4 mt-4">Changes and contact</h2>
  <p>If we change this policy we will update the date above. Questions or requests: <a href="mailto:<?= e($contact) ?>"><?= e($contact) ?></a>.</p>
</div></section>
<?php require 'includes/public_footer.php'; ?>

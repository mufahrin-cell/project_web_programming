<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth_check.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$publicTitle = 'About Us — ActiveFit';
$publicActiveNav = 'about';
$publicBodyClass = 'page-bg';
require_once __DIR__ . '/includes/public_header.php';
?>
<link rel="stylesheet" href="<?= e(url('assets/public.css')) ?>" />


  <section class="about-banner">
    <div class="container">
      <p class="aside-eyebrow">ABOUT ACTIVEFIT</p>
      <h1>Built to make fitness simpler and more consistent.</h1>
      <p>ActiveFit brings together gym membership management, transparent payment verification, and personal health tracking under one straightforward web platform.</p>
    </div>
  </section>

  <section class="section section-white">
    <div class="container about-split">
      <div>
        <h2 style="margin:0 0 14px;font-size:1.95rem;color:var(--navy-dark);">AZ FIT GYM</h2>
        <p style="color:var(--muted);line-height:1.7;margin:0 0 16px;">
            AZ FIT GYM is a fitness center that provides a comprehensive range of services to help individuals achieve their health and fitness goals. With state-of-the-art equipment, experienced trainers, and a supportive community, AZ FIT GYM offers a welcoming environment for people of all fitness levels.
        </p>
        <p style="color:var(--muted);line-height:1.7;margin:0 0 24px;">
            The gym offers a variety of workout options, including strength training, cardio exercises, group fitness classes, and personal training sessions. Members can access a wide range of equipment, from free weights and resistance machines to treadmills and stationary bikes. The trainers at AZ FIT GYM are knowledgeable and dedicated to helping members create personalized workout plans that suit their individual needs and goals.
        </p>
        <div class="hero-actions">
          <a class="btn-pub btn-pub-primary" href="<?= e(url('plans.php')) ?>">Browse Plans</a>
          <a class="btn-pub btn-pub-navy" href="<?= e(url('auth/register.php')) ?>">Create Member Account</a>
        </div>
      </div>
      <div class="about-photo" role="img" aria-label="ActiveFit gym dumbbell rack"></div>
    </div>
  </section>

  <section class="section">
    <div class="container">
      <div class="feature-grid">
        <article class="info-card">
          <h3>Opening Hours</h3>
          <p>Monday – Friday: 9:30 AM – 12:00 AM<br />Saturday – Sunday: 7:00 AM – 10:00 PM</p>
        </article>
        <article class="info-card">
          <h3>Address</h3>
          <p>12, Jalan SS 15/4, 47500Subang Jaya, Selangor.</p>
        </article>
        <article class="info-card">
          <h3>Contact Support</h3>
          <p>Questions about plans or account access? Reach our front desk at <strong>support@activefit.my</strong>.</p>
        </article>
      </div>
    </div>
  </section>

  <footer class="site-footer">
    <div class="container footer-inner">
      <span>&copy; <?= date('Y') ?> ActiveFit Gym Management &amp; Health Tracking System.</span>
      <div class="footer-links">
        <a href="<?= e(url('index.php')) ?>">Home</a>
        <a href="<?= e(url('about.php')) ?>">About Us</a>
        <a href="<?= e(url('plans.php')) ?>">Plans</a>
        <a href="<?= e(url('auth/login.php')) ?>">Login</a>
      </div>
    </div>
  </footer>
</body>
</html>

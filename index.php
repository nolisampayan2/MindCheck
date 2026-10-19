<?php
declare(strict_types=1);

require_once __DIR__ . '/database/connection.php';
require_once __DIR__ . '/includes/public_feedback.php';

$publicFeedbackRating = normalizePublicFeedbackRating($_GET['rating'] ?? null);

try {
    $publicReviews = fetchPublicFeedback($conn, $publicFeedbackRating);
} catch (Throwable $exception) {
    error_log('MindCheck public feedback lookup failed.');
    http_response_code(503);
    exit('MindCheck is temporarily unavailable.');
}
?>
<!doctype html>
<html lang="en">
  <head>
    <link rel="icon" href="assets/favicon/favicon.ico" sizes="any">
    <link rel="icon" type="image/png" sizes="32x32" href="assets/favicon/favicon-32x32.png">
    <link rel="icon" type="image/png" sizes="16x16" href="assets/favicon/favicon-16x16.png">
    <link rel="apple-touch-icon" sizes="180x180" href="assets/favicon/apple-touch-icon.png">
    <link rel="manifest" href="assets/favicon/site.webmanifest">
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />

    <link
      href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&family=Fraunces:opsz,wght@9..144,500;9..144,600;9..144,700&display=swap"
      rel="stylesheet"
    />
    <title>MindCheck</title>

    <!-- CSS -->
    <link rel="stylesheet" href="assets/css/variables.css" />
    <link rel="stylesheet" href="assets/css/style.css" />
    <link rel="stylesheet" href="assets/css/components.css" />
    <link rel="stylesheet" href="assets/css/responsive.css" />
  </head>

  <body>
    <header class="navbar">
      <div class="container nav-container">
        <a href="#" class="logo">
          🌿
          <span>MindCheck</span>
        </a>

        <button
          class="nav-toggle"
          type="button"
          aria-expanded="false"
          aria-controls="mobile-navigation"
          aria-label="Open navigation menu"
        >
          <span></span>
          <span></span>
          <span></span>
        </button>

        <div class="mobile-menu" id="mobile-navigation">
          <nav aria-label="Primary navigation">
            <ul class="nav-links">
              <li><a href="#home">Home</a></li>
              <li><a href="#features">Features</a></li>
              <li><a href="#about">About</a></li>
              <li><a href="#contact">Contact</a></li>
            </ul>
          </nav>

          <div class="nav-buttons">
            <a href="auth/login.php" class="btn-login"> Login </a>

            <a href="auth/register.php" class="btn-register"> Register </a>
          </div>
        </div>
      </div>
    </header>
    <section class="hero" id="home">
      <div class="hero-content">
        <span class="hero-tag"> 🌿 Welcome to MindCheck </span>

        <h1>
          A Safe Space
          <br />
          for Every Thought.
        </h1>

        <p>
          Write your thoughts through guided journaling, reflect on your
          emotions, and build healthier habits in a calm and supportive
          environment.
        </p>

        <div class="hero-buttons">
          <a href="auth/register.php" class="btn-primary"> Start Journaling </a>

          <a href="#features" class="btn-secondary"> Learn More </a>
        </div>
      </div>

      <div class="hero-image">
        <img src="assets/images/hero.svg" alt="MindCheck" />
      </div>
    </section>
    <!-- ==========================
        FEATURES
========================== -->

    <section class="features reveal" id="features">
      <div class="container">
        <div class="section-title">
          <span>🌿 Why Choose MindCheck?</span>

          <h2>Supporting Your Mental Wellness Journey</h2>

          <p>
            MindCheck helps students express their thoughts, understand their
            emotions, and develop healthier reflection habits through guided
            journaling.
          </p>
        </div>

        <div class="feature-grid">
          <div class="feature-card">
            <div class="feature-icon">📝</div>

            <h3>Guided Journaling</h3>

            <p>
              Answer meaningful prompts before writing to encourage deeper
              self-reflection.
            </p>
          </div>

          <div class="feature-card">
            <div class="feature-icon">😊</div>

            <h3>Emotion Analysis</h3>

            <p>
              Discover emotional patterns based on your journal entries and
              reflections.
            </p>
          </div>

          <div class="feature-card">
            <div class="feature-icon">📈</div>

            <h3>Personal Growth</h3>

            <p>
              View your emotional progress through interactive weekly insights
              and trends.
            </p>
          </div>
        </div>
      </div>
    </section>
    <section class="how-it-works reveal">
      <div class="section-header">
        <span class="section-tag">🌱 How It Works</span>

        <h2>Your Journey in Three Simple Steps</h2>

        <p>
          MindCheck makes journaling simple, supportive, and meaningful from
          start to finish.
        </p>
      </div>

      <div class="steps">
        <div class="step-card">
          <div class="step-icon">📝</div>

          <h3>Write</h3>

          <p>
            Express your thoughts using guided prompts designed to encourage
            self-reflection.
          </p>
        </div>

        <div class="step-arrow">→</div>

        <div class="step-card">
          <div class="step-icon">💚</div>

          <h3>Reflect</h3>

          <p>
            Receive supportive feedback and understand emotional patterns from
            your journal entries.
          </p>
        </div>

        <div class="step-arrow">→</div>

        <div class="step-card">
          <div class="step-icon">📈</div>

          <h3>Grow</h3>

          <p>
            View your emotional progress and build healthier habits over time.
          </p>
        </div>
      </div>
    </section>
    <!-- ==========================
     ABOUT SECTION
========================== -->

    <section class="about reveal" id="about">
      <div class="container about-container">
        <!-- Left Side -->
        <div class="about-image">
          <img src="assets/images/about.svg" alt="About MindCheck" />
        </div>

        <!-- Right Side -->
        <div class="about-content">
          <span class="section-tag"> 🌱 About MindCheck </span>

          <h2>Supporting Student Well-Being Through Guided Reflection</h2>

          <p>
            MindCheck is a web-based guided journaling platform designed for
            first-year college students of Pateros Technological College. It
            provides a safe and supportive space where students can express
            their thoughts, reflect on emotions, and build healthier habits
            through guided journaling.
          </p>

          <div class="about-list">
            <div class="about-item">✔ Guided Journaling</div>

            <div class="about-item">✔ Emotional Awareness</div>

            <div class="about-item">✔ Secure Journal Entries</div>

            <div class="about-item">✔ Progress Tracking</div>

            <div class="about-item">✔ Student-Friendly Interface</div>
          </div>

          <a href="#" class="btn-primary"> Learn More </a>
        </div>
      </div>
    </section>
    <!-- ==========================
     STUDENT FEEDBACK
========================== -->

    <section class="feedback reveal" id="feedback">
      <div class="container">
        <div class="section-header">
          <span class="section-tag">💬 Student Feedback</span>

          <h2>What Students Say About MindCheck</h2>

          <p>
            Read anonymous feedback shared with permission by MindCheck students.
          </p>
        </div>

        <nav class="feedback-filters" aria-label="Filter public student feedback by rating">
          <?php foreach ([null, 5, 4, 3, 2, 1] as $ratingFilter): ?>
            <?php
            $isActiveFilter = $publicFeedbackRating === $ratingFilter;
            $filterLabel = $ratingFilter === null ? 'All' : $ratingFilter . ' stars';
            $filterHref = $ratingFilter === null ? 'index.php#feedback' : '?rating=' . $ratingFilter . '#feedback';
            ?>
            <a class="feedback-filter<?= $isActiveFilter ? ' is-active' : '' ?>" href="<?= htmlspecialchars($filterHref, ENT_QUOTES, 'UTF-8') ?>"<?= $isActiveFilter ? ' aria-current="page"' : '' ?>><?= htmlspecialchars($filterLabel, ENT_QUOTES, 'UTF-8') ?></a>
          <?php endforeach; ?>
        </nav>

        <?php if ($publicReviews === []): ?>
          <div class="feedback-empty" role="status">
            <p><?= $publicFeedbackRating === null
              ? 'No public student reviews are available yet.'
              : 'No ' . $publicFeedbackRating . '-star public reviews are available yet.' ?></p>
            <?php if ($publicFeedbackRating !== null): ?><a href="index.php#feedback">View all reviews</a><?php endif; ?>
          </div>
        <?php else: ?>
          <div class="testimonial-grid">
            <?php foreach ($publicReviews as $review): ?>
              <article class="testimonial-card">
                <div class="stars" aria-label="Rated <?= $review['rating'] ?> out of 5">
                  <span aria-hidden="true">
                    <?php for ($star = 1; $star <= 5; $star++): ?>
                      <?php if ($star <= $review['rating']): ?>
                        <svg class="review-star review-star--filled" viewBox="0 0 16 16" focusable="false"><path d="M3.612 15.443c-.396.228-.873-.118-.768-.562l.83-3.73-2.852-2.54c-.329-.293-.158-.835.283-.884l3.898-.431 1.552-3.506c.197-.445.829-.445 1.026 0l1.552 3.506 3.898.431c.441.049.612.591.283.884l-2.852 2.54.83 3.73c.105.444-.372.79-.768.562L8 13.187l-3.388 2.256z"/></svg>
                      <?php else: ?>
                        <svg class="review-star review-star--outline" viewBox="0 0 16 16" focusable="false"><path d="M2.866 14.85c-.078.444.389.791.784.593L8 13.187l4.35 2.256c.395.198.862-.149.784-.592l-.83-4.73 3.523-3.356c.329-.314.158-.888-.283-.95l-4.898-.696L8.465.792a.513.513 0 0 0-.93 0L5.354 5.12l-4.898.696c-.441.062-.612.636-.283.95l3.523 3.356-.83 4.73zm4.905-2.767-3.686 1.912.704-4.012L1.8 7.138l4.13-.587L8 2.446l2.07 4.105 4.13.587-2.989 2.845.704 4.012L8.23 12.083a.513.513 0 0 0-.461 0z"/></svg>
                      <?php endif; ?>
                    <?php endfor; ?>
                  </span>
                </div>

                <p><?= nl2br(htmlspecialchars($review['feedback_text'], ENT_QUOTES, 'UTF-8')) ?></p>

                <div class="user">
                  <div class="avatar" aria-hidden="true">&#128100;</div>
                  <div><h4>MindCheck Student</h4><span>Student Feedback</span></div>
                </div>
              </article>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </section>
    <!-- ==========================
     FAQ SECTION
========================== -->
    <section class="faq reveal" id="faq">
      <div class="section-header">
        <span class="section-tag">❓ Frequently Asked Questions</span>

        <h2>Got Questions? We've Got Answers</h2>

        <p>Find answers to the most common questions about MindCheck.</p>
      </div>

      <div class="faq-container">
        <div class="faq-item">
          <button class="faq-question">
            Is MindCheck free to use?

            <span class="faq-icon">&#9654;</span>
          </button>

          <div class="faq-answer">
            <p>
              Yes. MindCheck is designed for educational purposes and can be
              used by first-year college students without additional cost.
            </p>
          </div>
        </div>

        <div class="faq-item">
          <button class="faq-question">
            Are my journal entries private?

            <span class="faq-icon">&#9654;</span>
          </button>

          <div class="faq-answer">
            <p>
              Yes. Your journal entries are securely stored and can only be
              accessed through your personal account.
            </p>
          </div>
        </div>

        <div class="faq-item">
          <button class="faq-question">
            Can I view my previous journal entries?

            <span class="faq-icon">&#9654;</span>
          </button>

          <div class="faq-answer">
            <p>
              Absolutely. MindCheck allows students to review previous journal
              entries and monitor emotional progress over time.
            </p>
          </div>
        </div>

        <div class="faq-item">
          <button class="faq-question">
            Does MindCheck replace professional counseling?

            <span class="faq-icon">&#9654;</span>
          </button>

          <div class="faq-answer">
            <p>
              No. MindCheck is intended to support self-reflection and emotional
              awareness. It is not a substitute for professional mental health
              services.
            </p>
          </div>
        </div>
      </div>
    </section>
    <!-- ==========================
     CONTACT SECTION
========================== -->
    <section class="contact reveal" id="contact">
      <div class="section-header">
        <span class="section-tag"> 📩 Contact Us </span>

        <h2>We're Here to Help</h2>

        <p>
          Have questions about MindCheck? We'd love to hear from you. Feel free
          to reach out using the information below.
        </p>
      </div>

      <div class="contact-container">
        <div class="contact-card">
          <div class="contact-icon" aria-hidden="true">📧</div>

          <h3>Email</h3>

          <p>
            <a class="contact-link" href="mailto:mindcheck.support@gmail.com">
              mindcheck.support@gmail.com
            </a>
          </p>

          <p>Send us your questions, feedback, or technical concerns.</p>
        </div>

        <div class="contact-card">
          <div class="contact-icon" aria-hidden="true">💬</div>

          <h3>Questions &amp; Inquiries</h3>

          <p>Have questions about MindCheck or need assistance using the platform?</p>

          <p>Reach out through our official email or Facebook page.</p>
        </div>

        <div class="contact-card">
          <div class="contact-icon" aria-hidden="true">📱</div>

          <h3>Facebook</h3>

          <p>
            <a
              class="contact-link"
              href="https://www.facebook.com/people/MindCheck-Support/61595377830961/"
              target="_blank"
              rel="noopener noreferrer">
              MindCheck Support
            </a>
          </p>

          <p>Follow our page for MindCheck updates and announcements.</p>
        </div>
      </div>

      <a href="#home" class="contact-btn"> Back to Top ↑ </a>
    </section>

    <!-- ==========================
     FOOTER
========================== -->

    <footer>
      <div class="footer-content">
        <h2>MindCheck</h2>

        <p>Supporting Student Well-Being Through Guided Reflection.</p>

        <p class="footer-copy">
          © 2026 MindCheck

          <br />

          Pateros Technological College
        </p>
      </div>
    </footer>

    <script src="assets/js/script.js"></script>
  </body>
</html>

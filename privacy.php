<?php
declare(strict_types=1);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="MindCheck Privacy Policy for the student-developed academic research prototype.">
    <title>Privacy Policy | MindCheck</title>
    <link rel="icon" type="image/x-icon" href="assets/favicon/favicon.ico">
    <link rel="icon" type="image/png" sizes="32x32" href="assets/favicon/favicon-32x32.png">
    <link rel="icon" type="image/png" sizes="16x16" href="assets/favicon/favicon-16x16.png">
    <link rel="stylesheet" href="assets/css/legal.css">
</head>
<body>
    <a class="skip-link" href="#main-content">Skip to policy content</a>

    <header class="legal-header">
        <div class="legal-header__inner">
            <a class="legal-brand" href="index.php" aria-label="MindCheck home">MindCheck</a>
            <nav class="legal-nav" aria-label="Public navigation">
                <a href="index.php">Home</a>
                <a href="terms.php">Terms of Service</a>
                <a href="auth/login.php">Student Login</a>
                <a class="legal-nav__register" href="auth/register.php">Register</a>
            </nav>
        </div>
    </header>

    <main id="main-content" class="legal-main">
        <article class="legal-document" aria-labelledby="policy-title">
            <header class="legal-document__header">
                <p class="legal-eyebrow">PRIVACY &amp; DATA PROTECTION</p>
                <h1 id="policy-title">MindCheck Privacy Policy</h1>
                <dl class="legal-meta">
                    <div>
                        <dt>Version</dt>
                        <dd>2.0</dd>
                    </div>
                    <div>
                        <dt>Effective Date</dt>
                        <dd>October 9, 2026</dd>
                    </div>
                    <div>
                        <dt>Project</dt>
                        <dd>MindCheck: A Web-Based Guided Journaling and Emotional Support System for First-Year College Students of Pateros Technological College</dd>
                    </div>
                    <div>
                        <dt>Contact Email</dt>
                        <dd><a href="mailto:mindcheck.support@gmail.com">mindcheck.support@gmail.com</a></dd>
                    </div>
                </dl>
            </header>

            <section aria-labelledby="introduction">
                <h2 id="introduction">1. Introduction</h2>
                <p>MindCheck is a student-developed academic research prototype designed to support guided journaling, emotional self-reflection, and research evaluation.</p>
                <p>MindCheck is developed and operated by its student project team. It is not an official service operated by Pateros Technological College (PTC), and it does not provide professional counseling, medical diagnosis, or emergency intervention.</p>
                <p>This Privacy Policy explains what personal information MindCheck collects, how it is used, who may access it, which external service providers are involved, and how participants may exercise their privacy rights.</p>
            </section>

            <section aria-labelledby="information-collected">
                <h2 id="information-collected">2. Information We Collect</h2>
                <p>Depending on how you use MindCheck, we may collect:</p>
                <ul>
                    <li><strong>Account information:</strong> Name, student ID, email address, registration details, and account preferences.</li>
                    <li><strong>Journal information:</strong> Written journal entries, selected prompts, dates, and related records.</li>
                    <li><strong>AI-generated information:</strong> Detected emotion categories, summaries, supportive reflections, and separate automated safety-screening results.</li>
                    <li><strong>Feedback:</strong> Reviews, ratings, or comments submitted through MindCheck.</li>
                    <li><strong>Security and recovery information:</strong> Protected authentication records, recovery verification records, and information needed to maintain account security.</li>
                    <li><strong>Research evaluation information:</strong> Responses voluntarily provided through separate research questionnaires, including Google Forms when used.</li>
                </ul>
                <p>Journal entries may contain personal or sensitive information that participants choose to write. Participants are encouraged to avoid including unnecessary identifying or highly sensitive details.</p>
                <p>Research evaluation may use fictional or non-sensitive journal entries where permitted by the approved research procedures.</p>
            </section>

            <section aria-labelledby="information-use">
                <h2 id="information-use">3. How We Use Information</h2>
                <p>MindCheck processes information to:</p>
                <ul>
                    <li>Create, authenticate, and manage student accounts.</li>
                    <li>Save and display journal entries and journal history.</li>
                    <li>Generate AI-assisted emotional analysis and supportive reflections.</li>
                    <li>Perform separate automated safety screening.</li>
                    <li>Provide account recovery and security features.</li>
                    <li>Receive feedback and evaluate system quality.</li>
                    <li>Support authorized project administration and academic research evaluation.</li>
                    <li>Generate reports and aggregated findings for the capstone study.</li>
                </ul>
                <p>Information is not intended to be used for clinical diagnosis or professional mental-health assessment.</p>
            </section>

            <section aria-labelledby="access">
                <h2 id="access">4. Who Can Access Your Information</h2>
                <p>Students can access their own account information and journal history through their authenticated accounts.</p>
                <p>Other students cannot access a participant's written journal entries through their own accounts.</p>
                <p>However, <strong>authorized MindCheck Admin and Super Admin accounts can review identifiable written journal entries</strong>, including associated student information, AI-generated summaries, supportive reflections, emotional classifications, and safety-screening results.</p>
                <p>This access is intended for authorized project operation, system evaluation, and approved research procedures. Journal content is read-only within the administrator journal-review interface.</p>
                <p>Aggregated analytics and reports are separate from identifiable journal review.</p>
                <p>MindCheck administrators are members of the authorized project team, not necessarily PTC personnel or qualified mental-health professionals.</p>
            </section>

            <section aria-labelledby="external-services">
                <h2 id="external-services">5. External Service Providers</h2>

                <h3>Groq — AI Processing</h3>
                <p>MindCheck uses Groq's AI inference services to process eligible written journal entries for emotional analysis and separate automated safety screening.</p>
                <p>Eligible journal text is transmitted to Groq for processing. Journal text itself may contain identifying or sensitive information entered by the student.</p>
                <p>MindCheck's Groq Inference API Zero Data Retention setting has been enabled. Based on the provider documentation reviewed by the project team, this setting limits provider retention of inference inputs and outputs for certain monitoring purposes. It does not prevent transmission or processing, collection of applicable usage metadata, or storage of analysis results within MindCheck.</p>

                <h3>Resend — Email Recovery</h3>
                <p>MindCheck uses Resend to deliver password-recovery verification emails.</p>
                <p>The recipient email address and verification email content are shared with Resend for delivery. Journal entries, account passwords, and security-question answers are not included in these recovery email requests.</p>
                <p>Resend's documented standard retention period for email content and related delivery information is generally 30 days for its Free, Pro, and Scale plans, subject to applicable exceptions and changes in provider policies.</p>

                <h3>Hostinger — Website Hosting</h3>
                <p>MindCheck uses Hostinger to host its website and database.</p>
                <p>Account records, journal entries, and related application information are stored in the hosting environment. Hostinger may process or access information as necessary to provide hosting, backup, security, and support services under its applicable policies.</p>
                <p>The project's hosting configuration currently uses automated weekly backups. Backup retention and removal depend on the hosting service's applicable procedures and policies.</p>
            </section>

            <section aria-labelledby="ai-limitations">
                <h2 id="ai-limitations">6. AI Limitations and Safety Information</h2>
                <p>AI-generated emotion classifications, summaries, and supportive reflections may be inaccurate.</p>
                <p>Automated safety screening may identify content that warrants attention, but it is not a diagnosis, professional risk assessment, guaranteed emergency alert, or substitute for human judgment.</p>
                <p>MindCheck does not provide continuous professional monitoring or guarantee emergency intervention.</p>
                <p>Participants experiencing serious emotional distress should seek assistance from trusted individuals, qualified professionals, or appropriate emergency services.</p>
            </section>

            <section aria-labelledby="protection">
                <h2 id="protection">7. Data Protection and Security</h2>
                <p>MindCheck uses technical and administrative safeguards intended to protect personal information, including account authentication, access controls, protected password storage, and restricted administrator access.</p>
                <p>However, no internet-connected system can guarantee absolute security.</p>
                <p>Authorized project members are expected to handle identifiable participant information responsibly and use it only for legitimate project and approved research purposes.</p>
            </section>

            <section aria-labelledby="retention">
                <h2 id="retention">8. Data Retention and Deletion</h2>
                <p>The project team proposes retaining identifiable research participant information only for the period necessary to complete the approved capstone research.</p>
                <p><strong>The proposed deletion deadline is within 90 calendar days after final capstone research approval</strong>, subject to confirmation by the research adviser and any applicable legal or academic requirements.</p>
                <p>The planned cleanup scope includes identifiable participant accounts, journals, associated AI and safety records, feedback, identifiable research questionnaire responses, and applicable stored media and project-controlled copies.</p>
                <p>Students can delete individual written journal entries through the available application functionality. Full account deletion is not currently available as a self-service feature.</p>
                <p>Account or broader deletion requests may be submitted to the project team for review and appropriate action. The full research cleanup procedure must be established and verified before the proposed deletion schedule is implemented.</p>
                <p>Some information may remain temporarily in provider-managed backups or records subject to provider retention schedules or applicable legal requirements. Properly anonymized aggregate research findings may be retained where permitted.</p>
            </section>

            <section aria-labelledby="rights">
                <h2 id="rights">9. Your Privacy Rights</h2>
                <p>Subject to applicable law and verification requirements, participants may request:</p>
                <ul>
                    <li>Information about how their personal data is processed.</li>
                    <li>Access to personal information held by the project.</li>
                    <li>Correction of inaccurate account information.</li>
                    <li>Deletion of eligible personal information.</li>
                    <li>Assistance with privacy concerns or questions.</li>
                </ul>
                <p>Requests may be sent to <strong><a href="mailto:mindcheck.support@gmail.com">mindcheck.support@gmail.com</a></strong>.</p>
                <p>The project team will review requests in accordance with applicable privacy requirements and its available administrative procedures.</p>
            </section>

            <section aria-labelledby="research-participation">
                <h2 id="research-participation">10. Academic Research Participation</h2>
                <p>Participation in MindCheck's research evaluation is voluntary.</p>
                <p>The proposed eligibility requirement for student research participants is <strong>first-year PTC students aged 18 years or older</strong>, subject to research adviser approval.</p>
                <p>Research participants will receive a separate informed-consent explanation before completing the evaluation questionnaire. Acceptance of website Terms of Service does not replace informed consent to participate in academic research.</p>
                <p>Declining the research evaluation should not be treated as consent to collect research questionnaire responses.</p>
            </section>

            <section aria-labelledby="changes">
                <h2 id="changes">11. Changes to This Policy</h2>
                <p>The project team may update this Privacy Policy when MindCheck's functionality, data-processing practices, research requirements, or service providers change.</p>
                <p>Material changes should be communicated appropriately before they affect participants.</p>
            </section>

            <section aria-labelledby="contact">
                <h2 id="contact">12. Contact Information</h2>
                <p>For questions about privacy, personal information, or MindCheck project operations, contact:</p>
                <p><strong>MindCheck Student Development Team</strong><br><strong>Email:</strong> <a href="mailto:mindcheck.support@gmail.com">mindcheck.support@gmail.com</a></p>
                <p>MindCheck is a student-developed academic capstone project involving Pateros Technological College students and is not an official PTC-operated counseling or mental-health service.</p>
            </section>
        </article>
    </main>

    <footer class="legal-footer">
        <p>&copy; <?php echo date('Y'); ?> MindCheck Student Project Team</p>
        <p><a href="index.php">Return to MindCheck</a></p>
    </footer>
</body>
</html>

<?php
require_once __DIR__ . '/config/database.php';

$company = setting('company_name', 'Binary MLM');
$formEnabled = setting('contact_form_enabled', '1') === '1';

$contact = [
    'person' => setting('contact_person', ''),
    'phone' => setting('contact_phone'),
    'whatsapp' => preg_replace('/\D+/', '', (string) setting('contact_whatsapp')),
    'email' => setting('contact_email', setting('support_email', '')),
    'alt_phone' => setting('contact_alt_phone'),
    'address' => setting('contact_address'),
    'city' => setting('contact_city'),
    'state' => setting('contact_state'),
    'country' => setting('contact_country', ''),
    'pincode' => setting('contact_pincode'),
    'map_url' => setting('contact_map_url'),
    'facebook' => setting('contact_facebook'),
    'instagram' => setting('contact_instagram'),
    'twitter' => setting('contact_twitter'),
    'youtube' => setting('contact_youtube'),
    'telegram' => setting('contact_telegram'),
];

$fullAddress = trim(implode(', ', array_filter([
    $contact['address'],
    $contact['city'],
    $contact['state'],
    $contact['pincode'],
    $contact['country'],
])));

$errors = [];
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $formEnabled) {
    if (!csrf_verify()) {
        $errors[] = 'Your session expired. Please reload the page and try again.';
    }
    $name = trim((string) ($_POST['name'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $phone = trim((string) ($_POST['phone'] ?? ''));
    $subject = trim((string) ($_POST['subject'] ?? ''));
    $message = trim((string) ($_POST['message'] ?? ''));

    if ($name === '') {
        $errors[] = 'Name is required.';
    }
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Valid email is required.';
    }
    if ($message === '' || strlen($message) < 10) {
        $errors[] = 'Message must be at least 10 characters.';
    }

    if (!$errors) {
        try {
            $pdo->prepare('INSERT INTO contact_inquiries (name, email, phone, subject, message, status, ip_address) VALUES (?,?,?,?,?,?,?)')
                ->execute([
                    $name,
                    $email,
                    $phone !== '' ? $phone : null,
                    $subject !== '' ? $subject : null,
                    $message,
                    'new',
                    $_SERVER['REMOTE_ADDR'] ?? null,
                ]);
            $success = true;
        } catch (Throwable $e) {
            $errors[] = 'Could not send your message. Please try again later.';
        }
    }
}

$social = array_filter([
    'Facebook' => $contact['facebook'],
    'Instagram' => $contact['instagram'],
    'Twitter' => $contact['twitter'],
    'YouTube' => $contact['youtube'],
    'Telegram' => $contact['telegram'],
]);

$pageTitle = 'Contact Us | ' . $company;
$pageDescription = 'Contact ' . $company . ' — phone, WhatsApp, email, or send a message.';
$lpBodyClass = 'lp lp-contact';
$lpExtraCss = 'assets/css/contact.css';
require __DIR__ . '/includes/site_header.php';
?>
    <main>
        <section class="lp-contact-hero">
            <div class="lp-contact-hero-stage" aria-hidden="true">
                <div class="lp-contact-hero-wash"></div>
            </div>
            <div class="lp-shell lp-contact-hero-inner">
                <p class="lp-kicker lp-contact-kicker">Contact</p>
                <h1>Talk to <?= e($company) ?></h1>
                <p class="lp-contact-lead">Reach <?= e($contact['person'] ?: 'our team') ?> — questions on registration, activation, or support.</p>
            </div>
        </section>

        <section class="lp-section lp-contact-body">
            <div class="lp-shell">
                <div class="lp-contact-layout">
                    <aside class="lp-contact-reach">
                        <p class="lp-kicker lp-kicker-dark">Get in touch</p>
                        <h2>Direct lines</h2>
                        <p class="lp-contact-reach-sub">Prefer a quick reply? Use phone, WhatsApp, or email below.</p>

                        <div class="lp-contact-rows">
                            <?php if ($contact['person']): ?>
                            <div class="lp-contact-row">
                                <span class="lp-contact-row-label">Contact person</span>
                                <span class="lp-contact-row-value"><?= e($contact['person']) ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if ($contact['phone']): ?>
                            <a class="lp-contact-row" href="tel:<?= e(preg_replace('/\s+/', '', $contact['phone'])) ?>">
                                <span class="lp-contact-row-label">Phone</span>
                                <span class="lp-contact-row-value"><?= e($contact['phone']) ?></span>
                            </a>
                            <?php endif; ?>
                            <?php if ($contact['whatsapp']): ?>
                            <a class="lp-contact-row" href="https://wa.me/<?= e($contact['whatsapp']) ?>" target="_blank" rel="noopener">
                                <span class="lp-contact-row-label">WhatsApp</span>
                                <span class="lp-contact-row-value">Chat with support</span>
                            </a>
                            <?php endif; ?>
                            <?php if ($contact['email']): ?>
                            <a class="lp-contact-row" href="mailto:<?= e($contact['email']) ?>">
                                <span class="lp-contact-row-label">Email</span>
                                <span class="lp-contact-row-value"><?= e($contact['email']) ?></span>
                            </a>
                            <?php endif; ?>
                            <?php if ($contact['alt_phone']): ?>
                            <div class="lp-contact-row">
                                <span class="lp-contact-row-label">Alternate</span>
                                <span class="lp-contact-row-value"><?= e($contact['alt_phone']) ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if ($fullAddress): ?>
                            <div class="lp-contact-row">
                                <span class="lp-contact-row-label">Address</span>
                                <span class="lp-contact-row-value"><?= e($fullAddress) ?></span>
                                <?php if ($contact['map_url']): ?>
                                <a class="lp-contact-map" href="<?= e($contact['map_url']) ?>" target="_blank" rel="noopener">Open in Maps →</a>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                        </div>

                        <?php if ($social): ?>
                        <div class="lp-contact-social">
                            <?php foreach ($social as $label => $url): ?>
                            <a href="<?= e($url) ?>" target="_blank" rel="noopener"><?= e($label) ?></a>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>
                    </aside>

                    <section class="lp-contact-form-panel" aria-labelledby="contact-form-title">
                        <p class="lp-kicker lp-kicker-dark">Message</p>
                        <h2 id="contact-form-title">Send a message</h2>

                        <?php if (!$formEnabled): ?>
                            <div class="lp-alert lp-alert-info">Contact form is currently disabled. Please use phone or email.</div>
                        <?php elseif ($success): ?>
                            <div class="lp-alert lp-alert-ok">Thank you! Your message has been sent. Our team will contact you soon.</div>
                            <a href="contact.php" class="lp-btn lp-btn-primary">Send another message</a>
                        <?php else: ?>
                            <?php if ($errors): ?>
                            <div class="lp-alert lp-alert-err"><?= e(implode(' ', $errors)) ?></div>
                            <?php endif; ?>
                            <form method="post" class="lp-contact-form">
                                <?= csrf_field() ?>
                                <div class="lp-contact-form-grid">
                                    <label class="lp-field">
                                        <span>Your name *</span>
                                        <input type="text" name="name" value="<?= e($_POST['name'] ?? '') ?>" required>
                                    </label>
                                    <label class="lp-field">
                                        <span>Email *</span>
                                        <input type="email" name="email" value="<?= e($_POST['email'] ?? '') ?>" required>
                                    </label>
                                    <label class="lp-field">
                                        <span>Phone</span>
                                        <input type="text" name="phone" value="<?= e($_POST['phone'] ?? '') ?>">
                                    </label>
                                    <label class="lp-field">
                                        <span>Subject</span>
                                        <input type="text" name="subject" value="<?= e($_POST['subject'] ?? '') ?>">
                                    </label>
                                </div>
                                <label class="lp-field">
                                    <span>Message *</span>
                                    <textarea name="message" rows="5" required><?= e($_POST['message'] ?? '') ?></textarea>
                                </label>
                                <button type="submit" class="lp-btn lp-btn-primary">Send message</button>
                            </form>
                        <?php endif; ?>
                    </section>
                </div>
            </div>
        </section>
    </main>
<?php require __DIR__ . '/includes/site_footer.php';

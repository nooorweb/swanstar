<?php
require_once __DIR__ . '/staff_application_helper.php';
$roles = STAFF_APP_ROLES;
$rulesHtml = staff_app_rules_html();
$formAction = 'staff_application_submit.php';
$installPath = str_replace('\\', '/', __DIR__);
$isOnizaInstall = strpos($installPath, 'oniza-voice') !== false;
if ($isOnizaInstall && is_file(__DIR__ . '/drozly_brand_helper.php')) {
    require_once __DIR__ . '/drozly_brand_helper.php';
}
$appBrandName = $isOnizaInstall ? staff_app_brand_label() : 'Swan Star Chat Room';
$logoUrl = $isOnizaInstall ? 'admin/src/assets/images/logo-drozly.png' : 'uploads/logos/logo.jpeg';
if (!is_file(__DIR__ . '/' . $logoUrl)) {
    $logoUrl = 'admin/src/assets/images/logo1.jpeg';
}
if (!is_file(__DIR__ . '/' . $logoUrl)) {
    $logoUrl = 'admin/src/assets/images/logo.png';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($appBrandName); ?> Official Form</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,400;0,9..40,500;0,9..40,600;0,9..40,700;1,9..40,400&family=Instrument+Serif:ital@0;1&display=swap" rel="stylesheet">
    <style>
        :root {
            --ink: #0c1222;
            --ink-soft: #3d4a63;
            --muted: #6b7a94;
            --line: #e2e8f0;
            --surface: #ffffff;
            --page: #f4f6f9;
            --accent: #0d9488;
            --accent-deep: #0f766e;
            --accent-soft: #ccfbf1;
            --navy: #0f1c2e;
            --navy-mid: #1a2d4a;
            --danger: #b91c1c;
            --ok: #047857;
            --radius: 14px;
            --shadow: 0 1px 2px rgba(15, 28, 46, 0.04), 0 12px 32px rgba(15, 28, 46, 0.08);
        }
        * { box-sizing: border-box; }
        html { scroll-behavior: smooth; }
        body {
            margin: 0;
            font-family: 'DM Sans', system-ui, sans-serif;
            background:
                radial-gradient(ellipse 80% 50% at 50% -20%, rgba(13, 148, 136, 0.12), transparent),
                linear-gradient(180deg, #eef2f7 0%, var(--page) 40%, #e8edf4 100%);
            color: var(--ink);
            line-height: 1.55;
            min-height: 100vh;
        }
        .hero {
            position: relative;
            background: linear-gradient(135deg, var(--navy) 0%, var(--navy-mid) 55%, #163a4a 100%);
            color: #fff;
            padding: 48px 20px 64px;
            overflow: hidden;
        }
        .hero::before {
            content: '';
            position: absolute;
            inset: 0;
            background:
                linear-gradient(90deg, transparent 0%, rgba(13,148,136,.15) 50%, transparent 100%),
                repeating-linear-gradient(-45deg, transparent, transparent 24px, rgba(255,255,255,.02) 24px, rgba(255,255,255,.02) 25px);
            pointer-events: none;
        }
        .hero-inner {
            position: relative;
            max-width: 720px;
            margin: 0 auto;
            text-align: center;
        }
        .hero-logo {
            width: 96px;
            height: 96px;
            object-fit: cover;
            border-radius: 20px;
            border: 2px solid rgba(255,255,255,.28);
            box-shadow: 0 12px 28px rgba(0,0,0,.28);
            background: #fff;
            margin: 0 auto 18px;
            display: block;
        }
        .brand-pill {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: rgba(255,255,255,.1);
            border: 1px solid rgba(255,255,255,.18);
            border-radius: 999px;
            padding: 6px 14px;
            font-size: 0.75rem;
            font-weight: 600;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: #99f6e4;
            margin-bottom: 14px;
        }
        .brand-pill span {
            width: 7px; height: 7px; border-radius: 50%;
            background: var(--accent); box-shadow: 0 0 0 3px rgba(13,148,136,.35);
        }
        .hero h1 {
            margin: 0;
            font-family: 'Instrument Serif', Georgia, serif;
            font-size: clamp(1.75rem, 4.5vw, 2.55rem);
            font-weight: 400;
            letter-spacing: -0.02em;
            line-height: 1.2;
        }
        .hero .lead {
            margin: 12px auto 0;
            max-width: 520px;
            color: rgba(255,255,255,.78);
            font-size: 0.98rem;
            font-weight: 400;
        }
        .wrap {
            max-width: 720px;
            margin: -36px auto 56px;
            padding: 0 16px;
            position: relative;
            z-index: 2;
        }
        .steps {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 8px;
            margin-bottom: 20px;
        }
        .step {
            background: var(--surface);
            border: 1px solid var(--line);
            border-radius: 10px;
            padding: 10px 8px;
            text-align: center;
            box-shadow: 0 1px 2px rgba(15,28,46,.04);
        }
        .step-num {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 22px; height: 22px;
            border-radius: 50%;
            background: var(--accent-soft);
            color: var(--accent-deep);
            font-size: 0.7rem;
            font-weight: 700;
            margin-bottom: 4px;
        }
        .step-label {
            font-size: 0.68rem;
            font-weight: 600;
            color: var(--ink-soft);
            letter-spacing: 0.02em;
        }
        .panel {
            background: var(--surface);
            border: 1px solid var(--line);
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            padding: 28px 28px 24px;
            margin-bottom: 16px;
        }
        .panel-head {
            display: flex;
            align-items: flex-start;
            gap: 14px;
            margin-bottom: 20px;
            padding-bottom: 16px;
            border-bottom: 1px solid var(--line);
        }
        .panel-icon {
            flex-shrink: 0;
            width: 40px; height: 40px;
            border-radius: 10px;
            background: linear-gradient(145deg, var(--accent-soft), #e0f2fe);
            color: var(--accent-deep);
            display: grid;
            place-items: center;
            font-size: 1.1rem;
        }
        .panel-head h2 {
            margin: 0;
            font-size: 1.15rem;
            font-weight: 700;
            letter-spacing: -0.02em;
            color: var(--ink);
        }
        .panel-head p {
            margin: 4px 0 0;
            font-size: 0.875rem;
            color: var(--muted);
        }
        .rules-shell {
            border: 1px solid var(--line);
            border-radius: 12px;
            background: linear-gradient(180deg, #f8fafc 0%, #fff 100%);
            max-height: 340px;
            overflow-y: auto;
            padding: 18px 20px;
        }
        .rules-block { font-size: 0.875rem; color: var(--ink-soft); }
        .rules-block h2 {
            font-family: 'Instrument Serif', Georgia, serif;
            font-size: 1.35rem;
            font-weight: 400;
            color: var(--ink);
            margin: 0 0 4px;
        }
        .rules-block .subtitle {
            color: var(--muted);
            margin: 0 0 16px;
            font-size: 0.85rem;
        }
        .rules-block h3 {
            font-size: 0.8rem;
            font-weight: 700;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            color: var(--accent-deep);
            margin: 18px 0 8px;
        }
        .rules-block ul { margin: 0 0 8px; padding-left: 18px; }
        .rules-block li { margin-bottom: 5px; }
        .rules-block p { margin: 0 0 8px; }
        .field { margin-bottom: 18px; }
        .field:last-child { margin-bottom: 0; }
        .field-label {
            display: block;
            font-size: 0.8rem;
            font-weight: 600;
            color: var(--ink-soft);
            margin-bottom: 8px;
            letter-spacing: 0.02em;
        }
        .req { color: var(--danger); }
        .input {
            width: 100%;
            border: 1px solid var(--line);
            border-radius: 10px;
            padding: 12px 14px;
            font-size: 0.95rem;
            font-family: inherit;
            background: #fafbfc;
            color: var(--ink);
            transition: border-color .15s, box-shadow .15s, background .15s;
        }
        .input:hover { background: #fff; }
        .input:focus {
            outline: none;
            background: #fff;
            border-color: var(--accent);
            box-shadow: 0 0 0 3px rgba(13, 148, 136, 0.15);
        }
        textarea.input { resize: vertical; min-height: 88px; }
        .upload-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 14px;
        }
        @media (min-width: 560px) {
            .upload-grid.three { grid-template-columns: 1fr 1fr 1fr; }
        }
        .upload-card {
            position: relative;
            border: 1.5px dashed #cbd5e1;
            border-radius: 12px;
            background: #f8fafc;
            padding: 18px 14px;
            text-align: center;
            transition: border-color .15s, background .15s;
            cursor: pointer;
        }
        .upload-card:hover, .upload-card.has-file {
            border-color: var(--accent);
            background: var(--accent-soft);
        }
        .upload-card input[type="file"] {
            position: absolute;
            inset: 0;
            opacity: 0;
            cursor: pointer;
            width: 100%;
            height: 100%;
        }
        .upload-ico {
            font-size: 1.4rem;
            margin-bottom: 6px;
            opacity: 0.85;
        }
        .upload-title {
            font-size: 0.8rem;
            font-weight: 700;
            color: var(--ink);
            margin-bottom: 2px;
        }
        .upload-hint {
            font-size: 0.7rem;
            color: var(--muted);
        }
        .upload-name {
            display: none;
            margin-top: 8px;
            font-size: 0.72rem;
            font-weight: 600;
            color: var(--accent-deep);
            word-break: break-all;
        }
        .upload-card.has-file .upload-name { display: block; }
        .role-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 8px;
        }
        @media (min-width: 520px) {
            .role-grid { grid-template-columns: 1fr 1fr; }
        }
        .role-option {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 12px 14px;
            border: 1px solid var(--line);
            border-radius: 10px;
            background: #fafbfc;
            cursor: pointer;
            transition: border-color .15s, background .15s, box-shadow .15s;
            font-size: 0.9rem;
            font-weight: 500;
        }
        .role-option:hover {
            border-color: #99f6e4;
            background: #fff;
        }
        .role-option:has(input:checked) {
            border-color: var(--accent);
            background: var(--accent-soft);
            box-shadow: 0 0 0 2px rgba(13,148,136,.12);
        }
        .role-option input {
            width: 16px; height: 16px;
            accent-color: var(--accent);
            margin: 0;
            flex-shrink: 0;
        }
        .agree-box {
            display: flex;
            gap: 12px;
            align-items: flex-start;
            padding: 16px;
            border-radius: 12px;
            background: linear-gradient(135deg, #f0fdfa, #f8fafc);
            border: 1px solid #99f6e4;
        }
        .agree-box input {
            margin-top: 3px;
            width: 18px; height: 18px;
            accent-color: var(--accent);
            flex-shrink: 0;
        }
        .agree-box span { font-size: 0.9rem; color: var(--ink-soft); }
        .issue-row {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
        }
        .chip {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 18px;
            border: 1px solid var(--line);
            border-radius: 999px;
            background: #fff;
            cursor: pointer;
            font-weight: 500;
            font-size: 0.9rem;
        }
        .chip:has(input:checked) {
            border-color: var(--accent);
            background: var(--accent-soft);
            color: var(--accent-deep);
        }
        .chip input { accent-color: var(--accent); }
        .actions-panel {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
        }
        .btn-submit {
            appearance: none;
            border: none;
            background: linear-gradient(135deg, var(--accent) 0%, var(--accent-deep) 100%);
            color: #fff;
            font-family: inherit;
            font-size: 0.95rem;
            font-weight: 700;
            padding: 14px 32px;
            border-radius: 10px;
            cursor: pointer;
            box-shadow: 0 8px 20px rgba(13, 148, 136, 0.28);
            transition: transform .12s, box-shadow .12s;
        }
        .btn-submit:hover {
            transform: translateY(-1px);
            box-shadow: 0 10px 24px rgba(13, 148, 136, 0.35);
        }
        .btn-submit:disabled {
            opacity: 0.65;
            cursor: not-allowed;
            transform: none;
        }
        .btn-clear {
            background: none;
            border: none;
            color: var(--muted);
            font-family: inherit;
            font-size: 0.9rem;
            font-weight: 600;
            cursor: pointer;
            padding: 8px 4px;
        }
        .btn-clear:hover { color: var(--ink); }
        #formAlert {
            display: none;
            padding: 14px 18px;
            border-radius: 12px;
            margin-bottom: 16px;
            font-size: 0.92rem;
            font-weight: 500;
        }
        #formAlert.success {
            display: block;
            background: #ecfdf5;
            color: var(--ok);
            border: 1px solid #a7f3d0;
            line-height: 1.55;
        }
        #formAlert.error {
            display: block;
            background: #fef2f2;
            color: var(--danger);
            border: 1px solid #fecaca;
        }
        .footer-note {
            text-align: center;
            color: var(--muted);
            font-size: 0.8rem;
            margin-top: 28px;
            padding-bottom: 24px;
        }
        .footer-note strong { color: var(--ink-soft); }
        @media (max-width: 520px) {
            .steps { grid-template-columns: repeat(2, 1fr); }
            .panel { padding: 22px 18px; }
            .hero { padding: 36px 16px 52px; }
        }
    </style>
</head>
<body>
    <header class="hero">
        <div class="hero-inner">
            <img class="hero-logo" src="<?php echo htmlspecialchars($logoUrl); ?>" alt="<?php echo htmlspecialchars($appBrandName); ?>" width="96" height="96">
            <div class="brand-pill"><span></span> Official Administration</div>
            <h1><?php echo htmlspecialchars($appBrandName); ?> Official Form</h1>
            <p class="lead">Apply for an administrative or management role. Your submission is reviewed by Super Admin with identity verification.</p>
        </div>
    </header>

    <div class="wrap">
        <div class="steps">
            <div class="step"><div class="step-num">1</div><div class="step-label">Read Rules</div></div>
            <div class="step"><div class="step-num">2</div><div class="step-label">Your Details</div></div>
            <div class="step"><div class="step-num">3</div><div class="step-label">Verify ID</div></div>
            <div class="step"><div class="step-num">4</div><div class="step-label">Submit</div></div>
        </div>

        <div id="formAlert"></div>

        <form id="staffForm" enctype="multipart/form-data">
            <section class="panel">
                <div class="panel-head">
                    <div class="panel-icon">📋</div>
                    <div>
                        <h2><?php echo htmlspecialchars($appBrandName); ?></h2>
                        <p>Official Administration &amp; Management Rules · Administration Hierarchy</p>
                    </div>
                </div>
                <div class="rules-shell">
                    <?php echo $rulesHtml; ?>
                </div>
            </section>

            <section class="panel">
                <div class="panel-head">
                    <div class="panel-icon">👤</div>
                    <div>
                        <h2>Personal Information</h2>
                        <p>Use your real name and <?php echo htmlspecialchars($appBrandName); ?> app user ID. Required fields marked *</p>
                    </div>
                </div>

                <div class="field">
                    <label class="field-label">Full Name <span class="req">*</span></label>
                    <input class="input" type="text" name="applicant_name" required maxlength="150" placeholder="Enter your full name" autocomplete="name">
                </div>
                <div class="field">
                    <label class="field-label">App User ID <span class="req">*</span></label>
                    <input class="input" type="text" name="app_user_id" required maxlength="50" placeholder="e.g. 90039510">
                </div>
                <div class="field">
                    <label class="field-label">Gmail / Email Address <span class="req">*</span></label>
                    <input class="input" type="email" name="applicant_email" required maxlength="190" placeholder="Enter your Gmail or email address" autocomplete="email">
                </div>
                <div class="field">
                    <label class="field-label">Country <span class="req">*</span></label>
                    <input class="input" type="text" name="country" required maxlength="100" placeholder="Your country" autocomplete="country-name">
                </div>
                <div class="field">
                    <label class="field-label">WhatsApp / WeChat <span class="req">*</span></label>
                    <input class="input" type="tel" name="whatsapp" required maxlength="100" placeholder="Contact number or WeChat ID">
                </div>
            </section>

            <section class="panel">
                <div class="panel-head">
                    <div class="panel-icon">🪪</div>
                    <div>
                        <h2>Identity Verification</h2>
                        <p>Clear JPG or PNG photos · max 8MB each · face and ID must be readable</p>
                    </div>
                </div>

                <div class="upload-grid three">
                    <label class="upload-card" data-upload="id_front">
                        <div class="upload-ico">⬆️</div>
                        <div class="upload-title">National ID Front <span class="req">*</span></div>
                        <div class="upload-hint">Tap to upload</div>
                        <div class="upload-name"></div>
                        <input type="file" name="id_front" accept="image/*" required>
                    </label>
                    <label class="upload-card" data-upload="id_back">
                        <div class="upload-ico">⬆️</div>
                        <div class="upload-title">National ID Back <span class="req">*</span></div>
                        <div class="upload-hint">Tap to upload</div>
                        <div class="upload-name"></div>
                        <input type="file" name="id_back" accept="image/*" required>
                    </label>
                    <label class="upload-card" data-upload="photo_verification">
                        <div class="upload-ico">📷</div>
                        <div class="upload-title">Photo Verification <span class="req">*</span></div>
                        <div class="upload-hint">Hold ID + show face</div>
                        <div class="upload-name"></div>
                        <input type="file" name="photo_verification" accept="image/*" required>
                    </label>
                </div>
            </section>

            <section class="panel">
                <div class="panel-head">
                    <div class="panel-icon">⭐</div>
                    <div>
                        <h2>Select Role <span class="req">*</span></h2>
                        <p>Choose the position you are applying for</p>
                    </div>
                </div>
                <div class="role-grid">
                    <?php foreach ($roles as $key => $label): ?>
                    <label class="role-option">
                        <input type="radio" name="role_requested" value="<?php echo htmlspecialchars($key); ?>" required>
                        <span><?php echo htmlspecialchars($label); ?></span>
                    </label>
                    <?php endforeach; ?>
                </div>
            </section>

            <section class="panel">
                <div class="panel-head">
                    <div class="panel-icon">✓</div>
                    <div>
                        <h2>Agreement <span class="req">*</span></h2>
                        <p>Confirmation is required before submission</p>
                    </div>
                </div>
                <label class="agree-box">
                    <input type="checkbox" name="agree_rules" value="1" required>
                    <span>I have read and agree to the Official Administration &amp; Management Rules of <?php echo htmlspecialchars($appBrandName); ?>. I understand that privileges may be revoked for policy violations.</span>
                </label>
            </section>

            <section class="panel">
                <div class="panel-head">
                    <div class="panel-icon">💬</div>
                    <div>
                        <h2>Feedback</h2>
                        <p>Optional — help us improve this form</p>
                    </div>
                </div>
                <div class="field">
                    <label class="field-label">Did you face any issue while submitting?</label>
                    <div class="issue-row">
                        <label class="chip"><input type="radio" name="had_form_issue" value="1"> Yes</label>
                        <label class="chip"><input type="radio" name="had_form_issue" value="0" checked> No</label>
                    </div>
                </div>
                <div class="field">
                    <label class="field-label">Details (if any)</label>
                    <textarea class="input" name="form_issue_details" rows="3" placeholder="Describe the issue or leave blank"></textarea>
                </div>
            </section>

            <section class="panel actions-panel">
                <button type="submit" class="btn-submit" id="submitBtn">Submit Application</button>
                <button type="reset" class="btn-clear" id="clearBtn">Clear form</button>
            </section>
        </form>

        <p class="footer-note">
            <strong><?php echo htmlspecialchars($appBrandName); ?></strong> · Applications are confidential and reviewed by Super Admin only.<br>
            Do not share login credentials or identity documents outside this form.
        </p>
    </div>

    <script>
        const form = document.getElementById('staffForm');
        const alertEl = document.getElementById('formAlert');
        const submitBtn = document.getElementById('submitBtn');

        document.querySelectorAll('.upload-card input[type="file"]').forEach(input => {
            input.addEventListener('change', function() {
                const card = this.closest('.upload-card');
                const nameEl = card.querySelector('.upload-name');
                if (this.files && this.files[0]) {
                    card.classList.add('has-file');
                    nameEl.textContent = this.files[0].name;
                } else {
                    card.classList.remove('has-file');
                    nameEl.textContent = '';
                }
            });
        });

        document.getElementById('clearBtn').addEventListener('click', function() {
            setTimeout(() => {
                document.querySelectorAll('.upload-card').forEach(c => {
                    c.classList.remove('has-file');
                    c.querySelector('.upload-name').textContent = '';
                });
            }, 0);
        });

        function showAlert(type, msg) {
            alertEl.className = type;
            alertEl.style.display = 'block';
            alertEl.textContent = msg;
            alertEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }

        form.addEventListener('submit', async function(e) {
            e.preventDefault();
            submitBtn.disabled = true;
            submitBtn.textContent = 'Submitting…';
            alertEl.className = '';
            alertEl.style.display = 'none';
            alertEl.textContent = '';

            try {
                const res = await fetch('<?php echo htmlspecialchars($formAction); ?>', {
                    method: 'POST',
                    body: new FormData(form)
                });
                const data = await res.json();
                if (data.status === 'success') {
                    showAlert('success', 'Your form has been submitted successfully and is currently under review. Our team will carefully verify the provided information. If any additional details are required, you will be contacted through the official channel. Thank you for your cooperation and patience.');
                    form.reset();
                    document.querySelectorAll('.upload-card').forEach(c => {
                        c.classList.remove('has-file');
                        c.querySelector('.upload-name').textContent = '';
                    });
                } else {
                    showAlert('error', data.message || 'Submission failed.');
                }
            } catch (err) {
                showAlert('error', 'Network error. Please try again.');
            } finally {
                submitBtn.disabled = false;
                submitBtn.textContent = 'Submit Application';
            }
        });
    </script>
</body>
</html>

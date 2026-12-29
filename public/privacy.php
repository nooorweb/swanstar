<?php
header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="en">
<head><base href="/api-h5/">
  <meta charset="UTF-8">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">
  <meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1,minimum-scale=1,user-scalable=no,viewport-fit=cover">
  <title>Swan Star Privacy Policy</title>
  <meta name="description" content="Swan Star Privacy Policy">
  <link rel="icon" href="https://swanstarvoice.online/uploads/logos/logo.png">
  <script src="brand.js"></script>
  <style>
    * { box-sizing: border-box; }
    html, body {
      margin: 0;
      padding: 0;
      background: #020100;
      color: hsla(0, 0%, 100%, .82);
      font-family: Arial, Helvetica, "PingFang SC", sans-serif;
    }
    .legal-mobile {
      width: 100%;
      max-width: 480px;
      min-height: 100vh;
      margin: 0 auto;
      background: #020100;
      direction: ltr;
    }
    .nav {
      position: sticky;
      top: 0;
      z-index: 10;
      width: 100%;
      height: 52px;
      display: flex;
      align-items: center;
      justify-content: center;
      background: #000;
    }
    .nav .title {
      color: #ffc21a;
      font-size: 17px;
      font-weight: 700;
    }
    .content {
      position: relative;
      min-height: calc(100vh - 52px);
      padding: 22px 14px 36px;
      background: linear-gradient(180deg, rgba(2,1,0,.1), rgba(2,1,0,.92) 230px);
      overflow-x: hidden;
    }
    .legal-panel {
      position: relative;
      padding: 22px 16px 28px;
      border: 1px solid rgba(255,194,26,.22);
      border-radius: 16px;
      background: rgba(10,7,3,.88);
      box-shadow: 0 16px 42px rgba(0,0,0,.42);
      overflow: hidden;
    }
    .legal-panel:before {
      content: "";
      position: absolute;
      left: 18px;
      right: 18px;
      top: 0;
      height: 1px;
      background: linear-gradient(90deg, transparent, rgba(255,194,26,.84), transparent);
    }
    .legal-brand {
      display: flex;
      align-items: center;
      margin-bottom: 22px;
    }
    .legal-brand-icon {
      width: 50px;
      height: 50px;
      border-radius: 12px;
      object-fit: cover;
      display: block;
      background: #111;
    }
    .legal-brand-text { margin-left: 12px; }
    .legal-brand-name {
      color: #ffc21a;
      font-size: 22px;
      line-height: 1.05;
      font-weight: 700;
    }
    .legal-brand-desc {
      margin-top: 4px;
      color: rgba(221,186,86,.72);
      font-size: 13px;
      line-height: 1.15;
      font-weight: 700;
    }
    .legal-eyebrow {
      margin-bottom: 10px;
      color: rgba(255,194,26,.72);
      font-size: 13px;
      line-height: 1;
      font-weight: 700;
      text-transform: uppercase;
    }
    .legal-title {
      margin: 0;
      color: #ffc21a;
      font-size: 28px;
      line-height: 1.08;
      font-weight: 800;
    }
    .legal-subtitle {
      margin: 12px 0 0;
      color: hsla(0,0%,100%,.58);
      font-size: 14px;
      line-height: 1.48;
    }
    .legal-body { margin-top: 26px; }
    .legal-body p, .legal-body li {
      color: hsla(0,0%,100%,.82);
      font-size: 15px;
      line-height: 1.78;
    }
    .legal-body p { margin: 0 0 12px; }
    .legal-body ul {
      margin: 6px 0 16px;
      padding-left: 20px;
    }
    .legal-body li {
      margin: 6px 0;
      list-style: disc;
    }
    .legal-body strong {
      display: inline-block;
      margin-top: 14px;
      color: #ffc21a;
      font-size: 17px;
      line-height: 1.35;
      font-weight: 800;
    }
    .legal-body a {
      color: #ffc21a;
      text-decoration: none;
      border-bottom: 1px solid rgba(255,194,26,.42);
    }
    .delete-account-frame {
      width: 100%;
      min-height: 820px;
      margin-top: 22px;
      border: 0;
      border-radius: 12px;
      background: #fff;
    }
    .recharge-frame {
      width: 100%;
      min-height: 100vh;
      border: 0;
      display: block;
      background: #0e0804;
    }
    body.recharge-mode .content { padding: 0; min-height: 100vh; }
    body.recharge-mode .nav { display: none; }
    #recharge-page { margin: 0; padding: 0; border: none; background: #0e0804; box-shadow: none; }
    #recharge-page:before { display: none; }
    .pay-subtitle { margin: 12px 0 0; color: hsla(0,0%,100%,.58); font-size: 14px; line-height: 1.5; }
    .wallet-card { margin-top: 24px; padding: 18px 14px; border: 1px solid rgba(255,194,26,.24); border-radius: 14px; background: rgba(255,255,255,.035); text-align: center; }
    .method-label { color: #fff; font-size: 18px; font-weight: 800; }
    .qr-wrap { width: 250px; max-width: 100%; margin: 18px auto; padding: 10px; border-radius: 13px; background: #fff; }
    .qr-wrap img { display: block; width: 100%; height: auto; border-radius: 6px; }
    .wallet-row { margin-top: 12px; padding: 13px; border-radius: 10px; background: rgba(0,0,0,.45); text-align: left; }
    .wallet-label { display: block; margin-bottom: 6px; color: rgba(255,255,255,.52); font-size: 12px; font-weight: 700; text-transform: uppercase; }
    .wallet-value { color: #fff; font-size: 14px; line-height: 1.5; font-weight: 700; word-break: break-all; }
    .network { color: #ffc21a; }
    .copy-btn { width: 100%; margin-top: 12px; padding: 12px 14px; border: 1px solid rgba(255,194,26,.5); border-radius: 10px; background: rgba(255,194,26,.12); color: #ffc21a; font-weight: 800; cursor: pointer; }
    .pay-warning { margin-top: 14px; padding: 12px 13px; border-left: 3px solid #ef4444; border-radius: 8px; background: rgba(239,68,68,.08); color: #fecaca; font-size: 13px; line-height: 1.55; text-align: left; }
    .pay-body { margin-top: 26px; }
    .pay-body h2 { margin: 26px 0 10px; color: #ffc21a; font-size: 20px; line-height: 1.3; }
    .pay-body p, .pay-body li { color: hsla(0,0%,100%,.82); font-size: 15px; line-height: 1.72; }
    .pay-body p { margin: 0 0 12px; }
    .pay-body ul, .pay-body ol { margin: 8px 0 16px; padding-left: 22px; }
    .pay-body li { margin: 8px 0; }
    .form-card { margin-top: 26px; padding: 18px 14px; border: 1px solid rgba(255,194,26,.28); border-radius: 14px; background: rgba(255,194,26,.035); text-align: left; }
    .form-card h2 { margin: 0 0 7px; color: #ffc21a; font-size: 20px; }
    .form-help { margin-bottom: 18px; color: hsla(0,0%,100%,.56); font-size: 13px; line-height: 1.5; }
    .field { margin-bottom: 15px; }
    .field label { display: block; margin-bottom: 7px; color: #fff; font-size: 13px; font-weight: 700; }
    .field input { width: 100%; min-height: 46px; padding: 11px 12px; border: 1px solid rgba(255,255,255,.16); border-radius: 10px; outline: none; background: rgba(0,0,0,.48); color: #fff; font: inherit; }
    .field input:focus { border-color: #ffc21a; box-shadow: 0 0 0 3px rgba(255,194,26,.1); }
    .upload { position: relative; padding: 18px 12px; border: 1px dashed rgba(255,194,26,.5); border-radius: 10px; text-align: center; background: rgba(0,0,0,.32); }
    .upload input { position: absolute; inset: 0; width: 100%; height: 100%; opacity: 0; cursor: pointer; }
    .upload-title { color: #ffc21a; font-size: 14px; font-weight: 800; }
    .upload-note { margin-top: 5px; color: hsla(0,0%,100%,.48); font-size: 12px; }
    #paymentPreview { display: none; width: 100%; max-height: 260px; margin-top: 12px; object-fit: contain; border-radius: 9px; background: #000; }
    .pay-submit { width: 100%; min-height: 48px; margin-top: 5px; border: 0; border-radius: 10px; background: linear-gradient(135deg,#ffc21a,#d79600); color: #160e05; font-weight: 900; cursor: pointer; font: inherit; }
    .pay-submit:disabled { opacity: .58; cursor: not-allowed; }
    .pay-message { display: none; margin-top: 14px; padding: 12px; border-radius: 9px; font-size: 14px; line-height: 1.5; }
    .pay-message.success { display: block; color: #bbf7d0; background: rgba(34,197,94,.12); border: 1px solid rgba(34,197,94,.32); }
    .pay-message.error { display: block; color: #fecaca; background: rgba(239,68,68,.1); border: 1px solid rgba(239,68,68,.3); }
    .pay-support { margin-top: 25px; padding-top: 18px; border-top: 1px solid rgba(255,255,255,.1); text-align: left; }
    .pay-support a { color: #ffc21a; text-decoration: none; word-break: break-all; }
    .hidden { display: none; }
  </style>
</head>
<body>
  <div class="legal-mobile">
    <div class="nav">
      <div class="title" id="page-title">Privacy Policy</div>
    </div>
    <div class="content">
      <section class="legal-panel" id="privacy-page">
        <div class="legal-brand">
          <img class="legal-brand-icon" src="https://swanstarvoice.online/uploads/logos/logo.png" alt="Swan Star">
          <div class="legal-brand-text">
            <div class="legal-brand-name">Swan Star</div>
            <div class="legal-brand-desc">Voice Chat Room</div>
          </div>
        </div>

        <div class="legal-head">
          <div class="legal-eyebrow">Swan Star Legal</div>
          <h1 class="legal-title">Privacy Policy</h1>
          <p class="legal-subtitle">
            Applies to: Swan Star—Voice Chat Room<br>
            Contact Email: support@swanstarvoice.online<br>
            Effective Date: March 21, 2026
          </p>
        </div>

        <div class="legal-body">
          <p><strong>1. Introduction</strong></p>
          <p>Swan Star—Voice Chat Room (“Swan Star”, “we”, “our”, or “us”) is a global voice-based social communication platform that enables users to participate in real-time voice chat rooms, interact socially, and engage with community features.</p>
          <p>We respect your privacy and are committed to protecting your personal data. This Privacy Policy explains in detail how we collect, use, store, share, and protect your information, as well as the rights you have regarding your personal data.</p>
          <p>By accessing or using Swan Star, you confirm that you have read, understood, and agreed to this Privacy Policy.</p>

          <p><strong>2. Scope of This Privacy Policy</strong></p>
          <p>This Privacy Policy applies to all users of Swan Star worldwide and covers all services provided through our application, including:</p>
          <ul>
            <li>Voice chat rooms and communication features</li>
            <li>Social interaction tools and user profiles</li>
            <li>Customer support services</li>
            <li>In-app systems and platform functionality</li>
            <li>Any related features, updates, or future services</li>
          </ul>
          <p>This policy does not apply to third-party services that may be linked or integrated within Swan Star, which are governed by their own privacy policies.</p>

          <p><strong>3. Information We Collect</strong></p>
          <p>We collect information in order to operate, maintain, secure, and improve our services.</p>

          <p><strong>3.1 Information You Provide Directly</strong></p>
          <p>When using Swan Star, you may voluntarily provide the following types of information:</p>
          <ul>
            <li>Account registration details (such as username, nickname, avatar, and optional profile information)</li>
            <li>Voice communication content, including audio interactions in voice chat rooms</li>
            <li>Text-based communications, such as messages or comments within the platform</li>
            <li>Customer support requests, feedback, and user-submitted reports</li>
            <li>Information provided during participation in community activities or events</li>
          </ul>

          <p><strong>3.2 Information Collected Automatically</strong></p>
          <p>When you access or use Swan Star, we may automatically collect technical and usage-related information, including:</p>
          <ul>
            <li>Device information (device model, operating system version, language settings, screen resolution)</li>
            <li>Network information (IP address, network type, mobile carrier information)</li>
            <li>Usage behavior (session duration, login timestamps, interaction patterns, feature usage)</li>
            <li>Device identifiers or similar technical identifiers (where permitted by applicable law)</li>
            <li>Application performance data (crash reports, error logs, diagnostic information)</li>
          </ul>
          <p>This information helps us maintain stability, improve performance, and detect technical issues.</p>

          <p><strong>3.3 Information from Third Parties</strong></p>
          <p>We may receive information from trusted third-party services, including:</p>
          <ul>
            <li>Authentication providers (such as Apple, Google, or Facebook login systems)</li>
            <li>Payment processors (transaction status and confirmation data)</li>
            <li>Security and fraud prevention partners (risk signals, abuse detection indicators)</li>
            <li>Analytics providers (aggregated usage insights)</li>
          </ul>
          <p>We only receive information necessary for service operation and security purposes.</p>

          <p><strong>4. How We Use Your Information</strong></p>
          <p>We use collected information for the following purposes:</p>

          <p><strong>4.1 Service Operation</strong></p>
          <ul>
            <li>To create and manage user accounts</li>
            <li>To provide voice chat and social interaction features</li>
            <li>To maintain platform functionality and stability</li>
            <li>To enable communication between users</li>
          </ul>

          <p><strong>4.2 Safety, Security, and Abuse Prevention</strong></p>
          <ul>
            <li>To detect and prevent fraudulent, abusive, or harmful behavior</li>
            <li>To enforce community guidelines and platform rules</li>
            <li>To protect users from harassment, spam, or unsafe interactions</li>
            <li>To maintain platform integrity and prevent misuse</li>
          </ul>

          <p><strong>4.3 Communication and Support</strong></p>
          <ul>
            <li>To respond to user inquiries and customer support requests</li>
            <li>To send important service-related notifications</li>
            <li>To inform users about updates or changes to services</li>
          </ul>

          <p><strong>4.4 Analytics and Improvement</strong></p>
          <ul>
            <li>To analyze usage patterns and improve product performance</li>
            <li>To optimize user experience and interface design</li>
            <li>To identify and fix technical issues</li>
          </ul>

          <p><strong>4.5 Legal and Compliance Purposes</strong></p>
          <ul>
            <li>To comply with applicable laws and regulations</li>
            <li>To respond to lawful requests from authorities</li>
            <li>To enforce our Terms of Service and legal rights</li>
          </ul>

          <p><strong>4.6 In-App Purchases and Virtual Currency</strong></p>
          <p>Swan Star offers optional paid features and virtual items, including but not limited to:</p>
          <ul>
            <li>Virtual coins and diamonds used within the app</li>
            <li>Virtual gifts sent to other users in voice chat rooms</li>
            <li>VIP memberships and premium features</li>
            <li>Chance-based rewards such as lucky gifts, promotional spins, and in-app games</li>
          </ul>
          <p>Payments may be processed through Google Play Billing, Apple In-App Purchase, or other authorized payment methods we support. All purchases are for virtual items or services within the app and have no real-world cash value unless required by applicable law. Virtual items are non-transferable outside the platform and are generally not redeemable for cash. Chance-based features involve random or variable outcomes; by using them you acknowledge that results are not guaranteed and may vary.</p>
          <p>Purchase and refund rules are also described in our Terms and Conditions. For billing questions, contact <a href="mailto:support@swanstarvoice.online">support@swanstarvoice.online</a>.</p>

          <p><strong>5. Legal Basis for Processing (Where Applicable)</strong></p>
          <p>In certain jurisdictions, including the European Economic Area (EEA), we process personal data under legal bases such as:</p>
          <ul>
            <li>Performance of a contract (providing the Swan Star service)</li>
            <li>Legitimate interests (platform safety, improvement, fraud prevention)</li>
            <li>Legal obligations (compliance with applicable laws)</li>
            <li>User consent (where explicitly required)</li>
          </ul>

          <p><strong>6. Data Sharing and Disclosure</strong></p>
          <p>We do not sell personal data.</p>
          <p>We may share information under the following circumstances:</p>

          <p><strong>6.1 Service Providers</strong></p>
          <p>We may share data with third-party service providers who assist in:</p>
          <ul>
            <li>Cloud hosting and infrastructure</li>
            <li>Analytics and performance monitoring</li>
            <li>Customer support systems</li>
            <li>Security and fraud prevention</li>
          </ul>
          <p>These providers are contractually obligated to protect your data.</p>

          <p><strong>6.2 Legal Requirements</strong></p>
          <p>We may disclose information if required to:</p>
          <ul>
            <li>Comply with applicable laws or legal processes</li>
            <li>Respond to lawful requests from government authorities</li>
            <li>Enforce our Terms of Service</li>
            <li>Protect the rights, safety, or security of users or the platform</li>
          </ul>

          <p><strong>6.3 Business Transfers</strong></p>
          <p>In the event of a merger, acquisition, or asset transfer, user data may be transferred as part of the transaction, subject to applicable privacy protections.</p>

          <p><strong>7. Data Retention</strong></p>
          <p>We retain personal data only for as long as necessary to:</p>
          <ul>
            <li>Provide services to users</li>
            <li>Fulfill legal obligations</li>
            <li>Maintain security and prevent fraud</li>
            <li>Resolve disputes and enforce agreements</li>
          </ul>
          <p>When data is no longer required, it will be securely deleted or anonymized.</p>
          <p>Retention periods may vary depending on the type of data and legal requirements.</p>

          <p><strong>8. Children’s Privacy and Protection</strong></p>
          <p>We take the protection of minors very seriously.</p>

          <p><strong>8.1 Age Restriction</strong></p>
          <p>Swan Star is intended for adults only. You must be at least <strong>18 years of age</strong> to create an account or use our services. By using Swan Star, you represent and warrant that you are 18 years of age or older.</p>

          <p><strong>8.2 No Intentional Collection from Minors</strong></p>
          <p>We do not knowingly collect personal data from anyone under 18 years of age.</p>
          <p>If we become aware that such data has been collected, we will take prompt steps to delete it.</p>

          <p><strong>8.3 Enforcement Actions</strong></p>
          <p>If we identify or reasonably suspect that a user is underage:</p>
          <ul>
            <li>We may suspend or restrict the account immediately</li>
            <li>We may delete associated personal data</li>
            <li>We may block further access to the platform</li>
          </ul>
          <p>These actions may be taken without prior notice when necessary to ensure safety and compliance.</p>

          <p><strong>8.4 Parental Rights</strong></p>
          <p>Parents or legal guardians may contact us to request:</p>
          <ul>
            <li>Review of suspected minor accounts</li>
            <li>Deletion of underage user data</li>
          </ul>
          <p>📧 <a href="mailto:support@swanstarvoice.online">support@swanstarvoice.online</a></p>
          <p>We will handle such requests in accordance with applicable laws.</p>

          <p><strong>9. Account Deletion and Data Rights</strong></p>
          <p>We provide users with control over their personal data.</p>

          <p><strong>9.1 Right to Delete Account</strong></p>
          <p>Users may request deletion of their account at any time via:</p>
          <ul>
            <li>In-app account deletion feature (if available)</li>
            <li>Email request to <a href="mailto:support@swanstarvoice.online">support@swanstarvoice.online</a></li>
          </ul>

          <p><strong>9.2 Effect of Deletion</strong></p>
          <p>After account deletion:</p>
          <ul>
            <li>Account access will be permanently disabled</li>
            <li>Personal data will be removed or anonymized where technically feasible</li>
            <li>Some data may be retained if required for legal compliance or security purposes</li>
            <li>Data recovery will not be possible</li>
          </ul>

          <p><strong>9.3 Processing Time</strong></p>
          <p>Deletion requests are generally processed within 7–30 days, depending on verification and system requirements.</p>

          <p><strong>10. Data Security</strong></p>
          <p>We implement reasonable technical and organizational measures to protect personal data, including:</p>
          <ul>
            <li>Secure data transmission protocols</li>
            <li>Encryption technologies where applicable</li>
            <li>Access control and authentication mechanisms</li>
            <li>Internal monitoring and security audits</li>
            <li>Anti-fraud and abuse prevention systems</li>
          </ul>
          <p>However, no system can guarantee absolute security.</p>

          <p><strong>11. International Data Transfers</strong></p>
          <p>Swan Star operates globally. Your information may be transferred to and processed in countries other than your country of residence.</p>
          <p>We take appropriate measures to ensure that such transfers comply with applicable data protection laws.</p>

          <p><strong>12. Your Rights</strong></p>
          <p>Depending on your jurisdiction, you may have the following rights:</p>
          <ul>
            <li>Access to your personal data</li>
            <li>Correction of inaccurate or incomplete data</li>
            <li>Deletion of your personal data</li>
            <li>Restriction of processing in certain circumstances</li>
            <li>Withdrawal of consent where applicable</li>
            <li>Data portability rights where required by law</li>
          </ul>
          <p>Requests can be submitted via <a href="mailto:support@swanstarvoice.online">support@swanstarvoice.online</a>.</p>

          <p><strong>13. Third-Party Services</strong></p>
          <p>Swan Star may integrate third-party services for functionality such as:</p>
          <ul>
            <li>Authentication (e.g. Google, Apple, or Facebook sign-in)</li>
            <li>Google Play Services and Firebase Cloud Messaging (push notifications)</li>
            <li>Firebase Analytics and crash reporting</li>
            <li>Cloud hosting and payment processing partners</li>
          </ul>
          <p><strong>We do not display third-party advertisements and do not use Google AdMob or similar advertising SDKs.</strong></p>
          <p>These third parties process data under their own privacy policies, and we encourage users to review those policies separately.</p>

          <p><strong>14. Changes to This Privacy Policy</strong></p>
          <p>We may update this Privacy Policy from time to time. Any changes will be reflected in the updated version published within the application or official channels.</p>
          <p>Continued use of Swan Star after changes indicates acceptance of the updated policy.</p>

          <p><strong>15. Contact Us</strong></p>
          <p>If you have any questions about this Privacy Policy or how we handle your data, please contact:</p>
          <p>📧 <a href="mailto:support@swanstarvoice.online">support@swanstarvoice.online</a></p>
        </div>
      </section>

      <section class="legal-panel hidden" id="child-safety-page">
        <div class="legal-brand">
          <img class="legal-brand-icon" src="https://swanstarvoice.online/uploads/logos/logo.png" alt="Swan Star">
          <div class="legal-brand-text">
            <div class="legal-brand-name">Swan Star</div>
            <div class="legal-brand-desc">Voice Chat Room</div>
          </div>
        </div>

        <div class="legal-head">
          <div class="legal-eyebrow">Swan Star Legal</div>
          <h1 class="legal-title">Child Safety Standards</h1>
          <p class="legal-subtitle">
            CSAE &amp; CSAM Policy<br>
            Applies to: Swan Star Voice Chat Room<br>
            Contact Email: support@swanstarvoice.online
          </p>
        </div>

        <div class="legal-body">
          <p><strong>1. Our Commitment</strong></p>
          <p>Swan Star Voice Chat Room is committed to protecting children and preventing any form of child sexual abuse, exploitation, grooming, or harmful behavior. We comply with applicable laws and regulations and prioritize the safety, dignity, and rights of children on our platform.</p>

          <p><strong>2. Scope</strong></p>
          <p>This policy applies to all users, content, communications, and activities within Swan Star Voice Chat Room, including user-generated content (UGC), voice chats, profiles, messages, reports, and moderation processes.</p>

          <p><strong>3. Child Safety Measures</strong></p>

          <p><strong>3.1 Age Restrictions</strong></p>
          <p>Swan Star is intended for adults only. Users must be at least <strong>18 years of age</strong>. Accounts found to belong to users under 18, or used to target minors, will be suspended or permanently removed.</p>

          <p><strong>3.2 Content Moderation</strong></p>
          <p>We use a combination of automated systems and human moderation to detect, review, and remove content that promotes, depicts, or facilitates child sexual abuse or exploitation.</p>

          <p><strong>3.3 Prohibited Conduct</strong></p>
          <p>The following activities are strictly prohibited:</p>
          <ul>
            <li>Child sexual abuse material (CSAM)</li>
            <li>Sexual exploitation of minors</li>
            <li>Grooming or solicitation of minors</li>
            <li>Sharing, requesting, or promoting inappropriate content involving children</li>
            <li>Any behavior that endangers the safety of children</li>
          </ul>
          <p>Violations may result in immediate account suspension, content removal, and reporting to relevant law enforcement authorities.</p>

          <p><strong>3.4 Reporting and Response</strong></p>
          <p>Users can report suspicious content, accounts, or behavior through in-app reporting tools or by contacting our support team. Reports related to child safety are reviewed as a priority and addressed as quickly as possible.</p>

          <p><strong>3.5 Cooperation with Authorities</strong></p>
          <p>Swan Star Voice Chat Room cooperates with child protection organizations and law enforcement agencies in investigating and reporting suspected child abuse or exploitation.</p>

          <p><strong>4. Transparency and Enforcement</strong></p>
          <p>We regularly review and update our child safety practices. Appropriate enforcement actions, including warnings, suspensions, permanent bans, and reporting to authorities, may be taken against users who violate this policy.</p>

          <p><strong>5. Contact Information</strong></p>
          <p>If you discover content or behavior involving child sexual abuse, exploitation, or any child safety concern, please contact us immediately:</p>
          <p>Support Email: <a href="mailto:support@swanstarvoice.online">support@swanstarvoice.online</a></p>
        </div>
      </section>

      <section class="legal-panel hidden" id="delete-account-page">
        <div class="legal-brand">
          <img class="legal-brand-icon" src="https://swanstarvoice.online/uploads/logos/logo.png" alt="Swan Star">
          <div class="legal-brand-text">
            <div class="legal-brand-name">Swan Star</div>
            <div class="legal-brand-desc">Voice Chat Room</div>
          </div>
        </div>

        <div class="legal-head">
          <div class="legal-eyebrow">Swan Star Account</div>
          <h1 class="legal-title">Delete Account</h1>
          <p class="legal-subtitle">
            Submit a request to permanently delete your Swan Star account and associated personal data.
          </p>
        </div>

        <iframe
          class="delete-account-frame"
          src="https://swanstarvoice.online/delete_user_account.php"
          title="Swan Star Account Deletion Request"
        ></iframe>
      </section>

      <section class="legal-panel hidden" id="payment-page">
        <div class="legal-brand">
          <img class="legal-brand-icon" src="https://swanstarvoice.online/uploads/logos/logo.png" alt="Swan Star" onerror="this.src='https://swanstarvoice.online/uploads/logos/logo.png'">
          <div class="legal-brand-text">
            <div class="legal-brand-name">Swan Star</div>
            <div class="legal-brand-desc">Voice Chat Room</div>
          </div>
        </div>

        <div class="legal-head">
          <div class="legal-eyebrow">Swan Star Payments</div>
          <h1 class="legal-title">Official Payment Method</h1>
          <p class="pay-subtitle">Send USDT on the Tron (TRC20) network only. You may use any wallet or exchange. Always verify the wallet address before sending.</p>
        </div>

        <div class="wallet-card">
          <div class="method-label">Send USDT (TRC20)</div>
          <div class="qr-wrap">
            <img src="usdt-trc20-qr.png?v=swanstar-qr" alt="USDT TRC20 wallet QR code">
          </div>
          <div class="wallet-row">
            <span class="wallet-label">Network</span>
            <span class="wallet-value network">Tron (TRC20)</span>
          </div>
          <div class="wallet-row">
            <span class="wallet-label">Official Wallet Address</span>
            <span class="wallet-value" id="wallet">THhXxikd5NJ23fBwcRX9Y7z7WzLYMUzWCx</span>
          </div>
          <button class="copy-btn" type="button" id="copyBtn">Copy Wallet Address</button>
          <div class="pay-warning"><strong>Important:</strong> Send USDT using the TRC20 network only. Do not send NFTs or use another network.</div>
        </div>

        <div class="pay-body">
          <h2>Official Payment Method</h2>
          <ul>
            <li>USDT on the Tron (TRC20) network is the only official payment method accepted on Swan Star Voice Chat Room.</li>
            <li>You may send USDT from any wallet or exchange (for example Trust Wallet, TronLink, OKX, Bybit, or others).</li>
            <li>All deposits, purchases, VIP subscriptions, and recharge transactions must be sent to the official wallet address shown above.</li>
            <li>Payments made through JazzCash, Easypaisa, Google Pay, PhonePe, bank transfer, agents, or any method other than USDT TRC20 are not recognized by Swan Star Voice Chat Room.</li>
          </ul>

          <h2>Important Notes</h2>
          <ol>
            <li>Users must send payments only to the official wallet address provided by Swan Star Voice Chat Room.</li>
            <li>Always verify the wallet address and select the TRC20 network before making a transaction.</li>
            <li>Swan Star Voice Chat Room is not responsible for payments sent to incorrect or unauthorized wallet addresses.</li>
            <li>Users must keep their transaction receipt or transaction ID (TXID) as proof of payment.</li>
            <li>Fake receipts, edited screenshots, or fraudulent transactions will result in account suspension or permanent ban.</li>
            <li>Payments made through unauthorized agents or third parties are entirely at the user's own risk.</li>
            <li>Payments sent through JazzCash, Easypaisa, Google Pay, PhonePe, bank transfer, or any method other than USDT TRC20 are not the responsibility of Swan Star Voice Chat Room.</li>
            <li>Swan Star Voice Chat Room does not guarantee the security, processing, verification, or recovery of unauthorized payments.</li>
            <li>All successful payments are subject to verification by the Swan Star Voice Chat Room Support Team.</li>
            <li>Refund requests will be reviewed according to the platform's refund policy.</li>
            <li>Users are responsible for network and transaction fees.</li>
            <li>By making a payment, users agree to all Swan Star Voice Chat Room rules and policies.</li>
          </ol>

          <h2>Disclaimer</h2>
          <p>Swan Star Voice Chat Room shall not be held liable for any loss of funds, payment disputes, scams, chargebacks, or transaction issues arising from any payment method other than USDT TRC20 sent to the official wallet. Users who choose alternative payment methods do so entirely at their own risk and responsibility.</p>
        </div>

        <form class="form-card" id="proofForm" enctype="multipart/form-data" novalidate>
          <h2>Submit Payment Proof</h2>
          <p class="form-help">After payment, submit the exact TXID and an original, unedited payment screenshot. Verification is not instant.</p>

          <div class="field">
            <label for="userId">Swan Star User ID</label>
            <input id="userId" name="user_id" inputmode="numeric" maxlength="20" placeholder="Enter your Swan Star User ID" required>
          </div>
          <div class="field">
            <label for="email">Gmail / Email Address</label>
            <input id="email" name="email" type="email" maxlength="190" autocomplete="email" placeholder="Enter the email where you want the decision" required>
          </div>
          <div class="field">
            <label for="amount">Amount Paid (USDT)</label>
            <input id="amount" name="amount_usdt" type="number" min="0.0001" step="0.0001" placeholder="e.g. 10" required>
          </div>
          <div class="field">
            <label for="txid">Transaction ID (TXID)</label>
            <input id="txid" name="txid" maxlength="150" placeholder="Paste the complete TXID" required>
          </div>
          <div class="field">
            <label>Payment Screenshot</label>
            <div class="upload">
              <input id="screenshot" name="payment_screenshot" type="file" accept="image/jpeg,image/png,image/webp" required>
              <div class="upload-title">Tap to upload payment screenshot</div>
              <div class="upload-note">JPG, PNG, or WebP · Maximum 8 MB</div>
            </div>
            <img id="paymentPreview" alt="Selected payment screenshot preview">
          </div>
          <button class="pay-submit" id="submitBtn" type="submit">Submit for Verification</button>
          <div class="pay-message" id="message" role="status"></div>
        </form>

        <div class="pay-support">
          <h2 style="color:#ffc21a;font-size:20px;">Support</h2>
          <p style="color:hsla(0,0%,100%,.82);font-size:15px;line-height:1.72;">For payment-related assistance, contact the official Swan Star Voice Chat Room Support Team only through authorized support channels.</p>
          <p><a href="mailto:support@swanstarvoice.online">support@swanstarvoice.online</a></p>
        </div>
      </section>

      <section class="legal-panel hidden" id="recharge-page">
        <iframe id="rechargeIframe" class="recharge-frame" title="Recharge Benefits" loading="lazy"></iframe>
      </section>
    </div>
  </div>

  <script>
    function resolvePageHash() {
      var params = new URLSearchParams(location.search);
      var p = (params.get('p') || '').toLowerCase();
      if (p === 'privacy') return '#/privacy';
      if (p === 'child-safety' || p === 'child_safety') return '#/child-safety';
      if (p === 'payment' || p === 'payment-method') return '#/payment-method';
      if (p === 'recharge' || p === 'recharge-benefits' || p === 'recharge_benefits') return '#/recharge';
      if (p === 'delete-account' || p === 'delete_account') return '#/delete-account';
      return location.hash || '';
    }
    function showPage() {
      var hash = (resolvePageHash() || location.hash || '#/privacy').toLowerCase();
      if (!hash || hash === '#/' || hash === '#') hash = '#/privacy';
      var childSafety = hash === '#/child-safety';
      var deleteAccount = hash === '#/delete-account';
      var payment = hash === '#/payment-method' || hash === '#/payment';
      var recharge = hash === '#/recharge' || hash === '#/recharge-benefits';
      document.getElementById('privacy-page').classList.toggle('hidden', childSafety || deleteAccount || payment || recharge);
      document.getElementById('child-safety-page').classList.toggle('hidden', !childSafety);
      document.getElementById('delete-account-page').classList.toggle('hidden', !deleteAccount);
      document.getElementById('payment-page').classList.toggle('hidden', !payment);
      document.getElementById('recharge-page').classList.toggle('hidden', !recharge);
      document.body.classList.toggle('recharge-mode', recharge);
      document.body.classList.toggle('payment-mode', payment);
      if (payment && typeof loadPaymentWallet === 'function') {
        loadPaymentWallet();
      }
      if (recharge) {
        var qs = new URLSearchParams(location.search);
        qs.delete('p');
        var iframe = document.getElementById('rechargeIframe');
        if (iframe) {
          var nextSrc = 'recharge.html' + (qs.toString() ? ('?' + qs.toString()) : '');
          if (iframe.getAttribute('data-src') !== nextSrc) {
            iframe.setAttribute('data-src', nextSrc);
            iframe.src = nextSrc;
          }
        }
      }
      var title = recharge
        ? 'Recharge Benefits'
        : (payment
        ? 'Official Payment Method'
        : (deleteAccount ? 'Delete Account' : (childSafety ? 'Child Safety Standards' : 'Privacy Policy')));
      document.getElementById('page-title').textContent = title;
      document.title = title + ' | ' + (window.LEGAL_BRAND && window.LEGAL_BRAND.name ? window.LEGAL_BRAND.name : 'Swan Star');
    }
    function bootLegalPage() {
      var hash = resolvePageHash().toLowerCase();
      if (!hash || hash === '#/' || hash === '#') {
        hash = '#/privacy';
      }
      if (location.hash !== hash) {
        location.hash = hash;
      }
      showPage();
    }
    window.addEventListener('hashchange', showPage);
    window.addEventListener('pageshow', bootLegalPage);
    document.addEventListener('DOMContentLoaded', function () {
      if (typeof applyLegalBrand === 'function') applyLegalBrand();
      bootLegalPage();
    });
    if (typeof applyLegalBrand === 'function') applyLegalBrand();
    bootLegalPage();

    (function () {
      var walletEl = document.getElementById('wallet');
      var copyBtn = document.getElementById('copyBtn');
      if (!walletEl || !copyBtn) return;
      copyBtn.addEventListener('click', async function () {
        var wallet = walletEl.textContent.trim();
        try {
          await navigator.clipboard.writeText(wallet);
          copyBtn.textContent = 'Wallet Address Copied';
        } catch (_) {
          var area = document.createElement('textarea');
          area.value = wallet;
          document.body.appendChild(area);
          area.select();
          document.execCommand('copy');
          area.remove();
          copyBtn.textContent = 'Wallet Address Copied';
        }
        setTimeout(function () { copyBtn.textContent = 'Copy Wallet Address'; }, 1800);
      });

      var fileInput = document.getElementById('screenshot');
      var preview = document.getElementById('paymentPreview');
      fileInput.addEventListener('change', function () {
        var file = fileInput.files && fileInput.files[0];
        if (!file) {
          preview.style.display = 'none';
          preview.removeAttribute('src');
          return;
        }
        preview.src = URL.createObjectURL(file);
        preview.style.display = 'block';
      });

      var form = document.getElementById('proofForm');
      var submitBtn = document.getElementById('submitBtn');
      var message = document.getElementById('message');
      form.addEventListener('submit', async function (event) {
        event.preventDefault();
        message.className = 'pay-message';
        message.textContent = '';
        if (!form.reportValidity()) return;
        var file = fileInput.files && fileInput.files[0];
        if (!file || file.size > 8 * 1024 * 1024) {
          message.className = 'pay-message error';
          message.textContent = 'Select a JPG, PNG, or WebP screenshot smaller than 8 MB.';
          return;
        }
        submitBtn.disabled = true;
        submitBtn.textContent = 'Submitting...';
        try {
          var apiBase = (location.origin || '').replace(/\/$/, '');
          if (!apiBase || apiBase.indexOf('localhost') !== -1) {
            var host = (location.hostname || '').toLowerCase();
            if (/oniza/i.test(host)) apiBase = 'https://onizavoice.online';
            else if (/foorparty/i.test(host)) apiBase = 'https://foorparty.online';
            else apiBase = 'https://swanstarvoice.online';
          }
          var response = await fetch(apiBase + '/payment_proof_submit.php', {
            method: 'POST',
            body: new FormData(form)
          });
          var data = await response.json();
          if (!response.ok || data.status !== 'success') {
            throw new Error(data.message || 'Submission failed');
          }
          message.className = 'pay-message success';
          message.textContent = data.message + ' Reference #' + data.submission_id;
          form.reset();
          preview.style.display = 'none';
          preview.removeAttribute('src');
        } catch (error) {
          message.className = 'pay-message error';
          message.textContent = error.message || 'Unable to submit. Please try again.';
        } finally {
          submitBtn.disabled = false;
          submitBtn.textContent = 'Submit for Verification';
        }
      });
    })();
  </script>
  <script src="payment-wallet.js"></script>
</body>
</html>

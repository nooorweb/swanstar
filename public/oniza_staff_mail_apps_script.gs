/**
 * Google Apps Script — Oniza staff mail relay (Hostinger From).
 *
 * Setup (one time):
 * 1. script.google.com → New project → paste Code.gs
 * 2. Project Settings → Script properties → add ONIZA_SMTP_PASS = Hostinger mailbox password
 * 3. Deploy → New deployment → Web app → Execute as: Me → Anyone
 * 4. Copy URL into oniza-voice/public/staff_app_mail_webhook.php
 *
 * Gmail "Send mail as" (recommended — fixes spam + shows info@onizavoice.online):
 * - Open digitalwavetechnologies19@gmail.com → Settings → Accounts → Send mail as
 * - Add info@onizavoice.online via SMTP smtp.hostinger.com:465
 * - Verify the address
 */

function doPost(e) {
  try {
    var data = JSON.parse(e.postData.contents);
    if (!data || data.key !== '<CHANGE_ME>') {
      return json({ ok: false, message: 'unauthorized' });
    }

    var to = String(data.to || '').trim();
    var subject = String(data.subject || '').trim();
    var html = String(data.html || '');
    var text = String(data.text || '');
    var fromEmail = String(data.fromEmail || 'info@onizavoice.online').trim();
    var fromName = String(data.fromName || 'Drozly Chat Support Team').trim();
    var replyTo = String(data.replyTo || fromEmail).trim();

    if (!to || !subject || !html) {
      return json({ ok: false, message: 'missing_fields' });
    }

    var opts = {
      htmlBody: html,
      name: fromName,
      replyTo: replyTo,
    };

    if (text) {
      opts.body = text;
    }

    // If Gmail "Send mail as" alias is verified, send from official mailbox.
    var aliases = GmailApp.getAliases();
    if (aliases.indexOf(fromEmail) !== -1) {
      opts.from = fromEmail;
    }

    GmailApp.sendEmail(to, subject, text || ' ', opts);
    return json({ ok: true, message: 'sent', from: opts.from || 'gmail_default', aliases: aliases });
  } catch (err) {
    return json({ ok: false, message: String(err) });
  }
}

function json(obj) {
  return ContentService.createTextOutput(JSON.stringify(obj)).setMimeType(ContentService.MimeType.JSON);
}

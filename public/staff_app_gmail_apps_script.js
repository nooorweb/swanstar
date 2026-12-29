/**
 * Google Apps Script — Staff Application Mail Bridge
 *
 * SETUP:
 * 1) Open https://script.google.com  (login as digitalwavetechnologies19@gmail.com)
 * 2) Open existing Staff Mail project OR New project → paste this whole file
 * 3) Deploy → Manage deployments → Edit → New version → Deploy
 *    - Execute as: Me
 *    - Who has access: Anyone
 *
 * fromEmail must be added in Gmail → Settings → Accounts → Send mail as
 * (e.g. support@swanstarvoice.online / support@swanstarvoice.online)
 */
function doPost(e) {
  try {
    var raw = (e && e.postData && e.postData.contents) ? e.postData.contents : '{}';
    var d = JSON.parse(raw);
    var to = String(d.to || '').trim();
    var subject = String(d.subject || 'Notification');
    var html = String(d.html || '');
    var fromName = String(d.fromName || 'Official Form');
    var fromEmail = String(d.fromEmail || '').trim();
    var key = String(d.key || '');

    if (key !== '<CHANGE_ME>') {
      return json_({ ok: false, message: 'unauthorized' });
    }
    if (!to || html === '') {
      return json_({ ok: false, message: 'missing_fields' });
    }

    var options = {
      htmlBody: html,
      name: fromName
    };

    // Prefer domain alias when configured in Gmail "Send mail as"
    if (fromEmail) {
      var aliases = [];
      try {
        aliases = GmailApp.getAliases() || [];
      } catch (aliasErr) {
        aliases = [];
      }
      if (aliases.indexOf(fromEmail) !== -1) {
        options.from = fromEmail;
      }
    }

    GmailApp.sendEmail(to, subject, strip_(html), options);
    return json_({ ok: true, message: 'sent', from: options.from || 'default' });
  } catch (err) {
    return json_({ ok: false, message: String(err) });
  }
}

function doGet() {
  return json_({ ok: true, message: 'staff mail bridge ready' });
}

function json_(obj) {
  return ContentService
    .createTextOutput(JSON.stringify(obj))
    .setMimeType(ContentService.MimeType.JSON);
}

function strip_(html) {
  return String(html).replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim();
}

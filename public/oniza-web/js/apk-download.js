(function () {
  const API = 'https://swanstarvoice.online/oniza_landing_apk.php';

  function formatCount(n) {
    if (n >= 1000000) return (n / 1000000).toFixed(1).replace(/\.0$/, '') + 'M';
    if (n >= 1000) return (n / 1000).toFixed(1).replace(/\.0$/, '') + 'K';
    return String(n);
  }

  function setBtnReady(btn, url) {
    btn.href = url;
    btn.classList.remove('is-disabled');
    btn.removeAttribute('aria-disabled');
    btn.onclick = null;
  }

  function setBtnWaiting(btn) {
    btn.href = '#download-app';
    btn.classList.add('is-disabled');
    btn.setAttribute('aria-disabled', 'true');
    btn.onclick = function (e) {
      e.preventDefault();
    };
  }

  async function loadApkInfo() {
    const countEl = document.getElementById('apkDownloadCount');
    const sizeEl = document.getElementById('apkFileSize');
    const sizeWrap = document.getElementById('apkSizeWrap');
    const btn = document.getElementById('apkDownloadBtn');
    const floatBtn = document.getElementById('apkFloatBtn');
    const unavailable = document.getElementById('apkUnavailableMsg');

    if (!countEl || !btn) return;

    countEl.textContent = '0';

    try {
      const res = await fetch(API, { cache: 'no-store' });
      const data = await res.json();

      countEl.textContent = formatCount(data.download_count || 0);

      if (data.available && data.download_url) {
        setBtnReady(btn, data.download_url);
        if (floatBtn) setBtnReady(floatBtn, data.download_url);
        if (unavailable) unavailable.style.display = 'none';
        if (data.file_size_mb > 0 && sizeWrap && sizeEl) {
          sizeWrap.style.display = 'block';
          sizeEl.textContent = data.file_size_mb + ' MB';
        }
      } else {
        setBtnWaiting(btn);
        if (floatBtn) setBtnWaiting(floatBtn);
        if (unavailable) unavailable.style.display = 'block';
      }
    } catch (e) {
      countEl.textContent = '0';
      setBtnWaiting(btn);
      if (floatBtn) setBtnWaiting(floatBtn);
      if (unavailable) {
        unavailable.style.display = 'block';
        unavailable.textContent = 'Download will be available after admin uploads APK.';
      }
    }

    function refreshCount() {
      fetch(API, { cache: 'no-store' })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          if (d.download_count != null) {
            countEl.textContent = formatCount(d.download_count);
          }
        })
        .catch(function () {});
    }

    btn.addEventListener('click', function () {
      if (btn.classList.contains('is-disabled')) return;
      setTimeout(refreshCount, 2500);
    });
    if (floatBtn) {
      floatBtn.addEventListener('click', function () {
        if (floatBtn.classList.contains('is-disabled')) return;
        setTimeout(refreshCount, 2500);
      });
    }
  }

  document.addEventListener('DOMContentLoaded', loadApkInfo);
})();

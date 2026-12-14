<?php declare(strict_types=1); ?>
<?php $title = $t('not_found.title', '404 Not Found'); ?>
<body data-page="not-found">
<div class="container py-5">
  <section class="card border-danger">
    <div class="card-body">
      <h1 class="h3 text-danger" data-i18n="not_found.page_title"><?= htmlspecialchars($t('not_found.page_title', '404 — Страница не найдена'), ENT_QUOTES, 'UTF-8') ?></h1>
<?php if (!empty($moduleHint)): ?>
      <p class="mb-2"><?= htmlspecialchars($t('not_found.module_inactive', 'Этот модуль не активирован. Перейдите в Администрирование → Модули и нажмите «Активировать».'), ENT_QUOTES, 'UTF-8') ?></p>
      <p class="mb-0">
        <button id="activateModuleBtn" class="btn btn-sm crm-btn-primary" data-module="<?= htmlspecialchars($moduleHint, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($t('not_found.activate_module', 'Активировать модуль'), ENT_QUOTES, 'UTF-8') ?></button>
        <a href="index.php?route=admin-modules" class="btn btn-sm crm-btn-secondary ms-2"><?= htmlspecialchars($t('not_found.go_modules', 'Перейти к модулям'), ENT_QUOTES, 'UTF-8') ?></a>
      </p>
      <div id="activateResult" class="mt-2" style="display:none"></div>
      <script nonce="<?= htmlspecialchars((string)($csp_nonce ?? ''), ENT_QUOTES, 'UTF-8') ?>">
      (function() {
        var t = (window.CRM && window.CRM.i18n) ? window.CRM.i18n.t.bind(window.CRM.i18n) : function(k, d) { return d; };
        document.getElementById('activateModuleBtn').addEventListener('click', async function() {
          var btn = this;
          var module = btn.dataset.module;
          var result = document.getElementById('activateResult');
          btn.disabled = true;
          btn.textContent = '…';
          result.style.display = 'block';
          result.innerHTML = '<span class="text-muted">' + t('not_found.activating', 'Активация ' + module + '…').replace('{module}', module) + '</span>';
          try {
            var activateUrl = window.CRM && window.CRM.api && window.CRM.api.buildUrl
              ? window.CRM.api.buildUrl('api/v1/modules/' + encodeURIComponent(module) + '/activate')
              : '/api/index.php?route=api/v1/modules/' + encodeURIComponent(module) + '/activate';
            var resp = await fetch(activateUrl, {
              method: 'POST',
              headers: {'Content-Type': 'application/json'},
              credentials: 'same-origin'
            });
            var data = await resp.json();
            if (data.success) {
              result.innerHTML = '<span class="text-success">' + t('not_found.module_activated', '✓ Модуль активирован.') + ' <a href="/web/index.php?route=' + encodeURIComponent('module-' + module) + '">' + t('not_found.open_module', 'Открыть модуль →') + '</a></span>';
            } else {
              result.innerHTML = '<span class="text-danger">✗ ' + (data.message || t('not_found.activation_error', 'Ошибка активации')) + '</span>';
              btn.disabled = false;
              btn.textContent = t('not_found.activate_module', 'Активировать модуль');
            }
          } catch (e) {
            result.innerHTML = '<span class="text-danger">✗ ' + t('not_found.network_error', 'Ошибка сети') + '</span>';
            btn.disabled = false;
            btn.textContent = t('not_found.activate_module', 'Активировать модуль');
          }
        });
      })();
      </script>
<?php else: ?>
      <p class="mb-0"><?= htmlspecialchars($t('not_found.message', 'Не найден маршрут:'), ENT_QUOTES, 'UTF-8') ?> <code><?= htmlspecialchars((string)$route, ENT_QUOTES, 'UTF-8') ?></code></p>
<?php endif; ?>
    </div>
  </section>
</div>

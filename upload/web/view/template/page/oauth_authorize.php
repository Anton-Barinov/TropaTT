<?php declare(strict_types=1); ?>
<?php $oauthError = trim((string)($oauth_error ?? '')); ?>
<?php $oauthData = is_array($oauth ?? null) ? $oauth : []; ?>
<body data-page="oauth-authorize" data-protected="1">
<div class="crm-app">
  <main class="crm-content">
    <div class="container-fluid" style="max-width: 720px;">
      <div class="crm-card p-4">
        <?php if ($oauthError !== ''): ?>
          <h1 class="h4 mb-2" data-i18n="oauth.error_title"><?= htmlspecialchars($t('oauth.error_title', 'Запрос на авторизацию отклонён'), ENT_QUOTES, 'UTF-8') ?></h1>
          <p class="text-danger" role="alert"><?= htmlspecialchars($oauthError, ENT_QUOTES, 'UTF-8') ?></p>
          <a class="btn btn-sm crm-btn-secondary" href="index.php?route=dashboard" data-i18n="oauth.back_dashboard"><?= htmlspecialchars($t('oauth.back_dashboard', 'Вернуться в CRM'), ENT_QUOTES, 'UTF-8') ?></a>
        <?php else: ?>
          <h1 class="h4 mb-2" data-i18n="oauth.authorize_title"><?= htmlspecialchars($t('oauth.authorize_title', 'Разрешить доступ к CRM'), ENT_QUOTES, 'UTF-8') ?></h1>
          <p class="crm-subtitle" data-i18n="oauth.authorize_subtitle"><?= htmlspecialchars($t('oauth.authorize_subtitle', 'Приложение запрашивает доступ к вашему аккаунту через OAuth. Проверьте права перед подтверждением.'), ENT_QUOTES, 'UTF-8') ?></p>
          <dl class="row mb-3">
            <dt class="col-sm-3" data-i18n="oauth.label_client"><?= htmlspecialchars($t('oauth.label_client', 'Приложение'), ENT_QUOTES, 'UTF-8') ?></dt>
            <dd class="col-sm-9">
              <strong><?= htmlspecialchars((string)($oauthData['client_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong>
              <?php if ((string)($oauthData['client_host'] ?? '') !== ''): ?>
                <div class="small text-muted">client_id: <code><?= htmlspecialchars((string)$oauthData['client_host'], ENT_QUOTES, 'UTF-8') ?></code></div>
              <?php endif; ?>
            </dd>
            <dt class="col-sm-3" data-i18n="oauth.label_user"><?= htmlspecialchars($t('oauth.label_user', 'Аккаунт'), ENT_QUOTES, 'UTF-8') ?></dt>
            <dd class="col-sm-9"><?= htmlspecialchars((string)($oauth_user['full_name'] ?? $oauth_user['login'] ?? ''), ENT_QUOTES, 'UTF-8') ?></dd>
            <dt class="col-sm-3" data-i18n="oauth.label_redirect"><?= htmlspecialchars($t('oauth.label_redirect', 'Возврат в'), ENT_QUOTES, 'UTF-8') ?></dt>
            <dd class="col-sm-9"><code style="word-break: break-all;"><?= htmlspecialchars((string)($oauthData['redirect_uri'] ?? ''), ENT_QUOTES, 'UTF-8') ?></code></dd>
            <dt class="col-sm-3" data-i18n="oauth.label_resource"><?= htmlspecialchars($t('oauth.label_resource', 'Ресурс'), ENT_QUOTES, 'UTF-8') ?></dt>
            <dd class="col-sm-9"><code style="word-break: break-all;"><?= htmlspecialchars((string)($oauthData['resource'] ?? ''), ENT_QUOTES, 'UTF-8') ?></code></dd>
          </dl>
          <h2 class="h6" data-i18n="oauth.scopes_heading"><?= htmlspecialchars($t('oauth.scopes_heading', 'Запрашиваемые права'), ENT_QUOTES, 'UTF-8') ?></h2>
          <ul class="mb-3">
            <?php foreach ((array)($oauth_scopes ?? []) as $scope): ?>
              <li><code><?= htmlspecialchars((string)$scope, ENT_QUOTES, 'UTF-8') ?></code></li>
            <?php endforeach; ?>
          </ul>
          <p class="small text-muted" data-i18n="oauth.token_notice"><?= htmlspecialchars($t('oauth.token_notice', 'Доступ предоставляется только для MCP-сервера и ограничен выбранными правами. Токен можно отозвать.'), ENT_QUOTES, 'UTF-8') ?></p>
          <form method="post" action="index.php?route=oauth-authorize" autocomplete="off">
            <input type="hidden" name="_csrf" value="<?= htmlspecialchars((string)($oauth_csrf ?? ''), ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="client_id" value="<?= htmlspecialchars((string)($oauthData['client_id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="redirect_uri" value="<?= htmlspecialchars((string)($oauthData['redirect_uri'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="response_type" value="code">
            <input type="hidden" name="code_challenge" value="<?= htmlspecialchars((string)($oauthData['code_challenge'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="code_challenge_method" value="<?= htmlspecialchars((string)($oauthData['code_challenge_method'] ?? 'S256'), ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="scope" value="<?= htmlspecialchars((string)($oauthData['scope'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="state" value="<?= htmlspecialchars((string)($oauthData['state'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="resource" value="<?= htmlspecialchars((string)($oauthData['resource'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
            <div class="d-flex gap-2">
              <button type="submit" name="decision" value="approve" class="btn crm-btn-primary" data-i18n="oauth.btn_approve"><?= htmlspecialchars($t('oauth.btn_approve', 'Разрешить доступ'), ENT_QUOTES, 'UTF-8') ?></button>
              <button type="submit" name="decision" value="deny" class="btn crm-btn-secondary" data-i18n="oauth.btn_deny"><?= htmlspecialchars($t('oauth.btn_deny', 'Отклонить'), ENT_QUOTES, 'UTF-8') ?></button>
            </div>
          </form>
        <?php endif; ?>
      </div>
    </div>
  </main>
</div>
</body>

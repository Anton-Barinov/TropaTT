(function () {
  'use strict';

  function t(key, fallback) {
    return (window.CRM && window.CRM.i18n && typeof window.CRM.i18n.t === 'function')
      ? window.CRM.i18n.t(key, fallback)
      : fallback;
  }

  function showAlert(id, message, type) {
    var node = document.getElementById(id);
    if (!node) return;
    node.classList.remove('d-none', 'alert-danger', 'alert-success', 'alert-warning');
    node.classList.add(type === 'error' ? 'alert-danger' : 'alert-success');
    node.textContent = String(message || '');
  }

  function hideAlert(id) {
    var node = document.getElementById(id);
    if (!node) return;
    node.classList.add('d-none');
    node.textContent = '';
  }

  function takeToken(names) {
    var params = new URLSearchParams(window.location.search || '');
    var value = '';
    for (var i = 0; i < names.length; i += 1) {
      value = String(params.get(names[i]) || '').trim();
      if (value !== '') {
        params.delete(names[i]);
        break;
      }
    }
    if (value === '') return '';
    var route = params.get('route') || '';
    if (!route) params.set('route', window.CRM.api.currentRoute ? window.CRM.api.currentRoute() : '');
    var nextQuery = params.toString();
    var nextUrl = window.location.pathname + (nextQuery ? ('?' + nextQuery) : '');
    if (window.history && typeof window.history.replaceState === 'function') {
      window.history.replaceState({}, document.title, nextUrl);
    }
    return value;
  }

  function passwordIsStrong(password) {
    var api = window.CRM && window.CRM.api;
    if (api && typeof api.isStrongPassword === 'function') {
      return api.isStrongPassword(password);
    }
    var value = String(password == null ? '' : password);
    if (value.length < 6) return false;
    return /[A-Z]/.test(value) && /[a-z]/.test(value) && /[0-9]/.test(value);
  }

  function request(path, body) {
    return window.CRM.api.request(path, {
      method: 'POST',
      auth: false,
      body: body
    });
  }

  function errorMessage(error, fallback) {
    var normalized = window.CRM.api.normalizeError(error, fallback);
    return window.CRM.api.formatErrorMessage(normalized);
  }

  function bindInvitationAccept() {
    var form = document.getElementById('invitationAcceptForm');
    if (!form || form.dataset.crmPublicAuthBound === '1') return;
    form.dataset.crmPublicAuthBound = '1';

    var tokenInput = form.querySelector('[name="invitation_token"]');
    if (tokenInput && !tokenInput.value) {
      tokenInput.value = takeToken(['token', 'invitation_token']);
    }

    form.addEventListener('submit', function (event) {
      event.preventDefault();
      hideAlert('invitationAcceptError');
      hideAlert('invitationAcceptSuccess');

      var body = {
        invitation_token: String((tokenInput && tokenInput.value) || '').trim(),
        login: String((form.querySelector('[name="login"]') || {}).value || '').trim(),
        full_name: String((form.querySelector('[name="full_name"]') || {}).value || '').trim(),
        password: String((form.querySelector('[name="password"]') || {}).value || '')
      };

      if (!body.invitation_token || !body.login || !body.full_name || !body.password) {
        showAlert('invitationAcceptError', t('js.br1.zapolnite_vse_obyazatelnye_polya', 'Заполните все обязательные поля.'), 'error');
        return;
      }
      if (!passwordIsStrong(body.password)) {
        showAlert('invitationAcceptError', t('js.br1.parol_dolzhen_soderzhat_minimum_12_simvolov', 'Пароль должен содержать минимум 6 символов, включая заглавные и строчные буквы и цифры.'), 'error');
        return;
      }

      var submitBtn = form.querySelector('button[type="submit"]');
      if (submitBtn) submitBtn.disabled = true;

      request('api/v1/security/invitations/accept', body).then(function (envelope) {
        var user = (envelope && envelope.data && envelope.data.user) || {};
        var login = String(user.login || '');
        var message = login
          ? t('invitation_accept.success_with_login', 'Приглашение принято. Ваш логин: ') + login + '. ' + t('invitation_accept.success_login_hint', 'Войдите в систему под этим логином и заданным паролем.')
          : t('js.br1.priglashenie_prinyato_voydite_v_sistemu_pod_novym_login', 'Приглашение принято. Войдите в систему под новым логином.');
        form.classList.add('d-none');
        showAlert('invitationAcceptSuccess', message, 'success');
        var loginLink = document.getElementById('invitationAcceptLoginLink');
        if (loginLink) loginLink.classList.remove('d-none');
      }).catch(function (error) {
        if (submitBtn) submitBtn.disabled = false;
        showAlert('invitationAcceptError', errorMessage(error, t('js.br1.ne_udalos_prinyat_priglashenie', 'Не удалось принять приглашение')), 'error');
      });
    });
  }

  function bindPasswordResetRequest() {
    var form = document.getElementById('passwordResetRequestForm');
    if (!form || form.dataset.crmPublicAuthBound === '1') return;
    form.dataset.crmPublicAuthBound = '1';

    form.addEventListener('submit', function (event) {
      event.preventDefault();
      hideAlert('passwordResetRequestError');
      hideAlert('passwordResetRequestSuccess');

      var identifier = String((form.querySelector('[name="identifier"]') || {}).value || '').trim();
      if (!identifier) {
        showAlert('passwordResetRequestError', t('js.br1.ukazhite_login_ili_email', 'Укажите логин или email.'), 'error');
        return;
      }

      var submitBtn = form.querySelector('button[type="submit"]');
      if (submitBtn) submitBtn.disabled = true;

      request('api/v1/security/password-reset', { identifier: identifier }).then(function () {
        if (submitBtn) submitBtn.disabled = false;
        showAlert('passwordResetRequestSuccess', t('js.br1.zapros_prinyat_esli_polzovatel_sushchestvuet_sbros_bude', 'Запрос принят. Если пользователь существует, сброс будет обработан.'), 'success');
      }).catch(function (error) {
        if (submitBtn) submitBtn.disabled = false;
        showAlert('passwordResetRequestError', errorMessage(error, t('js.br1.ne_udalos_otpravit_zapros', 'Не удалось отправить запрос')), 'error');
      });
    });
  }

  function bindPasswordResetConfirm() {
    var form = document.getElementById('passwordResetConfirmForm');
    if (!form || form.dataset.crmPublicAuthBound === '1') return;
    form.dataset.crmPublicAuthBound = '1';

    var tokenInput = form.querySelector('[name="reset_token"]');
    if (tokenInput && !tokenInput.value) {
      tokenInput.value = takeToken(['token', 'reset_token']);
    }

    form.addEventListener('submit', function (event) {
      event.preventDefault();
      hideAlert('passwordResetConfirmError');
      hideAlert('passwordResetConfirmSuccess');

      var resetToken = String((tokenInput && tokenInput.value) || '').trim();
      var password = String((form.querySelector('[name="new_password"]') || {}).value || '');
      if (!resetToken || !password) {
        showAlert('passwordResetConfirmError', t('js.br1.zapolnite_token_i_novyy_parol', 'Заполните токен и новый пароль.'), 'error');
        return;
      }
      if (!passwordIsStrong(password)) {
        showAlert('passwordResetConfirmError', t('js.br1.novyy_parol_dolzhen_soderzhat_minimum_8_simvolov', 'Пароль должен содержать не менее 6 символов, включая заглавные и строчные буквы и цифры.'), 'error');
        return;
      }

      var submitBtn = form.querySelector('button[type="submit"]');
      if (submitBtn) submitBtn.disabled = true;

      request('api/v1/security/password-reset/confirm', { reset_token: resetToken, new_password: password }).then(function () {
        if (submitBtn) submitBtn.disabled = false;
        showAlert('passwordResetConfirmSuccess', t('js.br1.parol_obnovlen_teper_vy_mozhete_voyti_v_sistemu', 'Пароль обновлен. Теперь вы можете войти в систему.'), 'success');
      }).catch(function (error) {
        if (submitBtn) submitBtn.disabled = false;
        showAlert('passwordResetConfirmError', errorMessage(error, t('js.br1.ne_udalos_vypolnit_sbros_parolya', 'Не удалось выполнить сброс пароля')), 'error');
      });
    });
  }

  function init() {
    if (!window.CRM || !window.CRM.api) return;
    bindInvitationAccept();
    bindPasswordResetRequest();
    bindPasswordResetConfirm();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();

(function () {
  if (!window.CMS || !CMS.api) {
    window.location.replace('login/login-sc.html');
    return;
  }

  CMS.api.get('/auth/me').then(function (result) {
    window.location.replace(result && result.user ? 'dashboard/dashboard.html' : 'login/login-sc.html');
  }).catch(function () {
    window.location.replace('login/login-sc.html');
  });
})();

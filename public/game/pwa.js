// 📲 Lets the phone install this game as an app (home screen, full screen). The game always loads its newest
// version from the website; the copy kept on the phone is used only when there is no internet.
(function () {
  var me = document.currentScript, app = me && me.getAttribute('data-app');
  if (!app || !('serviceWorker' in navigator)) return;
  navigator.serviceWorker.register('/' + app + '/sw.js', { scope: '/' + app + '/' }).catch(function () {});
})();

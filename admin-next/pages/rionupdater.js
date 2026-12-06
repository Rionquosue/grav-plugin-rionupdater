// Admin2 Updates page: the dashboard widget's component (admin-next/widgets/rionupdater.js), defined under
// the page's element name. Admin2 serves both as same-origin modules, so the widget module is imported
// beside this one with the page's tag, which it is given as its own.

const TAG = window.__GRAV_PAGE_TAG;

if (TAG && !customElements.get(TAG)) {
  const widget = new URL('widget', import.meta.url);
  widget.searchParams.set('tag', TAG);
  await import(widget.href);
}

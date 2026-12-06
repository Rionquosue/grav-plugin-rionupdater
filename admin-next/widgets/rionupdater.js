// Admin2 dashboard widget (and, through admin-next/pages/rionupdater.js, the Updates page): each package's
// installed version and latest release, from the last check. The refresh button checks GitHub again,
// Update now installs the updates the last check found, and a package that isn't installed gets an
// Install button. Admin2 sets window.__GRAV_WIDGET_TAG to the element name it mounts, and provides the
// signed-in API client (window.__GRAV_API) and toasts (window.__GRAV_TOAST).

const TAG = window.__GRAV_WIDGET_TAG;

const STYLE = `
  :host { display: block; height: 100%; }
  .card {
    box-sizing: border-box; height: 100%; display: flex; flex-direction: column; gap: .75rem;
    padding: 1rem; border: 1px solid var(--border); border-radius: var(--radius, .5rem);
    background: var(--card); color: var(--foreground); font-size: .8125rem;
  }
  .head { display: flex; align-items: center; justify-content: space-between; gap: .5rem; }
  .tools { margin-inline-start: auto; }
  .tools { display: flex; align-items: center; gap: .375rem; }
  h3 { margin: 0; font-size: .875rem; font-weight: 600; }
  button {
    font: inherit; font-size: .75rem; font-weight: 500; cursor: pointer; padding: .375rem .75rem;
    border: 0; border-radius: calc(var(--radius, .5rem) - 2px);
    background: var(--primary); color: var(--primary-foreground);
  }
  button:disabled { opacity: .5; cursor: default; }
  button.icon {
    display: inline-flex; align-items: center; justify-content: center; padding: .375rem;
    background: transparent; color: var(--muted-foreground); border: 1px solid var(--border);
  }
  button.icon:not(:disabled):hover { color: var(--foreground); }
  button.icon svg { width: .875rem; height: .875rem; }
  button.icon.spin svg { animation: spin 1s linear infinite; }
  @keyframes spin { to { transform: rotate(360deg); } }
  button.small { padding: .125rem .5rem; }
  ul { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: .5rem; }
  li { display: flex; align-items: center; justify-content: space-between; gap: .5rem; min-height: 1.5rem; }
  .name { font-weight: 500; }
  .versions { color: var(--muted-foreground); text-align: end; overflow-wrap: anywhere; }
  .badge { color: var(--primary); font-weight: 500; }
  .note { margin: 0; color: var(--muted-foreground); }
  .error { color: var(--destructive); }
`;

// Lucide's refresh-cw icon, as Admin2 uses for this widget.
const REFRESH = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8"/><path d="M21 3v5h-5"/><path d="M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16"/><path d="M8 16H3v5"/></svg>';

const ago = (seconds) => {
  const s = Math.max(0, Math.round(Date.now() / 1000 - seconds));
  if (s < 60) return 'just now';
  if (s < 3600) return `${Math.round(s / 60)} min ago`;
  if (s < 86400) return `${Math.round(s / 3600)} h ago`;
  return `${Math.round(s / 86400)} d ago`;
};

class RionUpdaterWidget extends HTMLElement {
  #rows = [];
  #checked = null;
  #error = '';
  #result = [];
  #busy = '';        // 'check', 'update' or the slug being installed
  #loading = true;

  connectedCallback() {
    if (!this.shadowRoot) {
      this.attachShadow({ mode: 'open' });
    }
    this.#render();
    this.#load(false);
  }

  async #load(check) {
    try {
      const status = await window.__GRAV_API.get(`/rionupdater/packages${check ? '?check=1' : ''}`);
      this.#rows = status.packages ?? [];
      this.#checked = status.checked ?? null;
      this.#error = '';
    } catch (e) {
      this.#error = e?.message ?? String(e);
    }
    this.#loading = false;
    this.#render();
  }

  async #run(busy, action) {
    this.#busy = busy;
    this.#render();
    try {
      const message = await action();
      if (message) {
        this.#result = message.split('; ');
        window.__GRAV_TOAST?.success(message);
      }
    } catch (e) {
      const message = e?.message ?? String(e);
      this.#result = [message];
      window.__GRAV_TOAST?.error(message);
    }
    this.#busy = '';
    this.#render();
  }

  #check() {
    this.#result = [];
    return this.#run('check', () => this.#load(true));
  }

  #update() {
    return this.#run('update', async () => {
      const { message } = await window.__GRAV_API.post('/rionupdater/update');
      await this.#load(false);
      return message;
    });
  }

  #install(slug) {
    return this.#run(slug, async () => {
      const { message } = await window.__GRAV_API.post('/rionupdater/install', { slug });
      await this.#load(false);
      return message;
    });
  }

  #render() {
    const el = (tag, className, text) => {
      const node = document.createElement(tag);
      if (className) node.className = className;
      if (text !== undefined) node.textContent = text;
      return node;
    };
    const busy = this.#busy !== '' || this.#loading;

    const card = el('div', 'card');

    const head = el('div', 'head');
    // On the Updates page the page title already says it.
    if (!this.localName.endsWith('--page')) head.append(el('h3', '', 'Updates'));
    const tools = el('div', 'tools');

    const refresh = el('button', `icon${this.#busy === 'check' ? ' spin' : ''}`);
    refresh.type = 'button';
    refresh.innerHTML = REFRESH;
    refresh.title = 'Check for updates';
    refresh.setAttribute('aria-label', 'Check for updates');
    refresh.disabled = busy;
    refresh.addEventListener('click', () => this.#check());
    tools.append(refresh);

    const updates = this.#rows.some((row) => row.update);
    const update = el('button', '', this.#busy === 'update' ? 'Updating…' : 'Update now');
    update.type = 'button';
    update.disabled = busy || !updates;
    update.title = updates ? 'Install every update found' : 'No updates found at the last check';
    update.addEventListener('click', () => this.#update());
    tools.append(update);

    head.append(tools);
    card.append(head);

    if (this.#loading) {
      card.append(el('p', 'note', 'Checking for updates…'));
    } else if (this.#error) {
      card.append(el('p', 'note error', this.#error));
    } else {
      const list = el('ul');
      for (const row of this.#rows) {
        const item = el('li');
        item.append(el('span', 'name', row.name));
        if (row.installed === null) {
          if (row.latest) {
            const install = el('button', 'small', this.#busy === row.slug ? 'Installing…' : 'Install');
            install.type = 'button';
            install.title = `Install ${row.name} ${row.latest}`;
            install.disabled = busy;
            install.addEventListener('click', () => this.#install(row.slug));
            item.append(install);
          } else {
            item.append(el('span', 'versions error', row.error ?? 'No release found'));
          }
        } else if (row.update) {
          const versions = el('span', 'versions', `${row.installed} → ${row.latest} `);
          versions.append(el('span', 'badge', 'Update available'));
          item.append(versions);
        } else if (row.latest && row.latest !== row.installed) {
          item.append(el('span', 'versions', `${row.installed} (latest: ${row.latest})`));
        } else if (row.error) {
          item.append(el('span', 'versions', `${row.installed} (check failed: ${row.error})`));
        } else {
          item.append(el('span', 'versions', row.installed));
        }
        list.append(item);
      }
      card.append(list);
      if (this.#checked) {
        card.append(el('p', 'note', `Last checked ${ago(this.#checked)}`));
      }
    }

    for (const line of this.#result) {
      card.append(el('p', 'note', line));
    }

    this.shadowRoot.replaceChildren(el('style', '', STYLE), card);
  }
}

if (TAG && !customElements.get(TAG)) {
  customElements.define(TAG, RionUpdaterWidget);
}

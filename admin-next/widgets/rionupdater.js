// Admin2 dashboard widget: each package's installed version and latest release, with an Update now button.
// Admin2 sets window.__GRAV_WIDGET_TAG to the element name it mounts, and provides the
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
  h3 { margin: 0; font-size: .875rem; font-weight: 600; }
  button {
    font: inherit; font-size: .75rem; font-weight: 500; cursor: pointer; padding: .375rem .75rem;
    border: 0; border-radius: calc(var(--radius, .5rem) - 2px);
    background: var(--primary); color: var(--primary-foreground);
  }
  button:disabled { opacity: .5; cursor: default; }
  ul { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: .5rem; }
  li { display: flex; align-items: baseline; justify-content: space-between; gap: .5rem; }
  .name { font-weight: 500; }
  .versions { color: var(--muted-foreground); text-align: end; overflow-wrap: anywhere; }
  .badge { color: var(--primary); font-weight: 500; }
  .note { margin: 0; color: var(--muted-foreground); }
  .error { color: var(--destructive); }
`;

class RionUpdaterWidget extends HTMLElement {
  #rows = [];
  #error = '';
  #result = [];
  #busy = false;
  #loading = true;

  connectedCallback() {
    if (!this.shadowRoot) {
      this.attachShadow({ mode: 'open' });
    }
    this.#render();
    this.#load();
  }

  async #load() {
    try {
      this.#rows = await window.__GRAV_API.get('/rionupdater/packages');
      this.#error = '';
    } catch (e) {
      this.#error = e?.message ?? String(e);
    }
    this.#loading = false;
    this.#render();
  }

  async #update() {
    this.#busy = true;
    this.#render();
    try {
      const { message } = await window.__GRAV_API.post('/rionupdater/update');
      this.#result = message.split('; ');
      window.__GRAV_TOAST?.success(message);
    } catch (e) {
      const message = e?.message ?? String(e);
      this.#result = [message];
      window.__GRAV_TOAST?.error(message);
    }
    this.#busy = false;
    await this.#load();
  }

  #render() {
    const el = (tag, className, text) => {
      const node = document.createElement(tag);
      if (className) node.className = className;
      if (text !== undefined) node.textContent = text;
      return node;
    };

    const card = el('div', 'card');

    const head = el('div', 'head');
    head.append(el('h3', '', 'Updates'));
    const button = el('button', '', this.#busy ? 'Updating…' : 'Update now');
    button.type = 'button';
    button.disabled = this.#busy || this.#loading;
    button.addEventListener('click', () => this.#update());
    head.append(button);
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
        const versions = el('span', 'versions', row.update ? `${row.installed} → ${row.latest} ` : row.installed);
        if (row.update) {
          versions.append(el('span', 'badge', 'Update available'));
        } else if (row.latest !== row.installed) {
          versions.textContent = `${row.installed} (latest: ${row.latest})`;
        }
        item.append(versions);
        list.append(item);
      }
      card.append(list);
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

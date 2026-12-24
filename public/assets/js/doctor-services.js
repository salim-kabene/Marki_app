(function () {
  'use strict';

  const modeLabels = {
    walk_in: "File d'attente",
    appointment: 'Rendez-vous',
    hybrid: 'Les deux',
    phone: 'Par téléphone'
  };

  // Chaque fragment Paramètres possède son propre état (y compris après un
  // changement de médecin). Ne jamais réutiliser une liste d'un ancien fragment.
  window.initMarkiDoctorServices = async function () {
    const section = document.getElementById('doctor-services-section');
    if (!section || section.dataset.dsInitialized === '1') return;
    section.dataset.dsInitialized = '1';
    const doctorId = section.dataset.doctorId;
    const $ = selector => section.querySelector(selector);
    const form = $('[data-ds-form]');
    const list = $('[data-ds-list]');
    const empty = $('[data-ds-empty]');
    const add = $('[data-ds-add]');
    const retry = $('[data-ds-retry]');
    const message = $('[data-ds-message]');
    const submit = $('[data-ds-submit]');
    const field = name => form.elements.namedItem(name);
    let services = [];
    let busy = false;
    let loaded = false;

    function setMessage(text = '', type = '') {
      message.textContent = text;
      message.className = 'v1-message' + (type ? ' is-' + type : '');
    }

    function updateControls() {
      add.disabled = busy || !loaded;
      retry.disabled = busy;
      for (const control of form.elements) control.disabled = busy;
      for (const button of list.querySelectorAll('button')) button.disabled = busy;
      submit.textContent = busy ? 'Enregistrement…' : 'Enregistrer';
      section.setAttribute('aria-busy', String(busy));
    }

    async function request(payload = null) {
      const url = 'api/doctor_services.php';
      const options = { cache: 'no-store', credentials: 'same-origin' };
      let target = url;
      if (payload) {
        options.method = 'POST';
        options.headers = { 'Content-Type': 'application/json' };
        options.body = JSON.stringify({ ...payload, expected_doctor_id: doctorId });
      } else {
        target += '?expected_doctor_id=' + encodeURIComponent(doctorId);
      }
      const response = await fetch(target, options);
      let result;
      try {
        result = await response.json();
      } catch (_) {
        throw new Error('Réponse du serveur invalide.');
      }
      if (!response.ok || !result?.ok) {
        throw new Error(result?.message || 'Une erreur est survenue.');
      }
      if (String(result.data?.doctor_id) !== doctorId || !Array.isArray(result.data?.services)) {
        throw new Error('Contexte médecin invalide. Rechargez les paramètres.');
      }
      return result.data.services;
    }

    function create(tag, className, content) {
      const el = document.createElement(tag);
      if (className) el.className = className;
      if (content !== undefined) el.textContent = String(content);
      return el;
    }

    function render() {
      if (!section.isConnected) return;
      list.replaceChildren();
      empty.hidden = !loaded || services.length !== 0;
      for (const item of services) {
        const row = create('li', 'ds-item');
        const info = create('div', 'ds-info');
        info.append(create('strong', 'ds-title', item.name));
        const meta = create('div', 'ds-meta');
        // textContent uniquement : aucun contenu saisi par l'utilisateur en HTML.
        meta.append(create('span', 'ds-pill', modeLabels[item.registration_mode] || 'Mode inconnu'));
        if (item.duration_minutes !== null) meta.append(create('span', 'ds-pill', item.duration_minutes + ' min'));
        if (item.daily_limit !== null) meta.append(create('span', 'ds-pill', 'Max. ' + item.daily_limit + '/jour'));
        meta.append(create('span', 'ds-pill' + (item.is_public ? '' : ' ds-pill--off'), item.is_public ? 'Visibilité prévue' : 'Interne'));
        meta.append(create('span', 'ds-pill' + (item.is_active ? '' : ' ds-pill--off'), item.is_active ? 'Active' : 'Désactivée'));
        info.append(meta);
        if (item.description) info.append(create('p', 'ds-description', item.description));
        const actions = create('div', 'ds-item-actions');
        const edit = create('button', 'v1-button v1-button--secondary', 'Modifier');
        edit.type = 'button';
        edit.setAttribute('aria-label', 'Modifier ' + item.name);
        edit.addEventListener('click', () => openForm(item));
        const toggle = create('button', 'v1-button v1-button--secondary', item.is_active ? 'Désactiver' : 'Réactiver');
        toggle.type = 'button';
        toggle.setAttribute('aria-label', (item.is_active ? 'Désactiver ' : 'Réactiver ') + item.name);
        toggle.addEventListener('click', () => changeActive(item));
        actions.append(edit, toggle);
        row.append(info, actions);
        list.append(row);
      }
      updateControls();
    }

    function syncDuration() {
      field('duration_minutes').required = ['appointment', 'hybrid'].includes(field('registration_mode').value);
    }

    function openForm(item = null) {
      if (busy || !loaded) return;
      if (!form.hidden && !window.confirm('Remplacer les informations actuellement saisies ?')) return;
      form.reset();
      field('id').value = item ? String(item.id) : '';
      field('name').value = item?.name ?? '';
      field('description').value = item?.description ?? '';
      field('registration_mode').value = item?.registration_mode ?? 'walk_in';
      field('duration_minutes').value = item?.duration_minutes ?? '';
      field('daily_limit').value = item?.daily_limit ?? '';
      field('is_public').checked = item ? Boolean(item.is_public) : true;
      $('[data-ds-form-title]').textContent = item ? 'Modifier la prestation' : 'Nouvelle prestation';
      syncDuration();
      form.hidden = false;
      setMessage();
      field('name').focus();
    }

    function closeForm() {
      form.hidden = true;
      form.reset();
      field('id').value = '';
      syncDuration();
      add.focus();
    }

    async function load() {
      if (busy) return;
      busy = true;
      loaded = false;
      retry.hidden = true;
      setMessage('Chargement des prestations…', 'info');
      updateControls();
      try {
        const result = await request();
        if (!section.isConnected) return;
        services = result;
        loaded = true;
        setMessage();
      } catch (error) {
        if (!section.isConnected) return;
        services = [];
        setMessage(error.message, 'error');
        retry.hidden = false;
      } finally {
        busy = false;
        render();
      }
    }

    async function mutate(payload, success, shouldClose = false) {
      if (busy || !loaded) return;
      busy = true;
      setMessage('Enregistrement…', 'info');
      updateControls();
      try {
        const result = await request(payload);
        if (!section.isConnected) return;
        services = result;
        if (shouldClose) {
          busy = false;
          updateControls();
          closeForm();
          busy = true;
        }
        setMessage(success, 'success');
      } catch (error) {
        if (!section.isConnected) return;
        setMessage(error.message, 'error');
      } finally {
        busy = false;
        render();
      }
    }

    function changeActive(item) {
      if (busy || !loaded) return;
      if (!form.hidden) {
        setMessage('Enregistrez ou annulez la modification en cours avant de changer un statut.', 'info');
        return;
      }
      if (item.is_active && !window.confirm('Désactiver cette prestation ? Elle restera dans votre historique.')) return;
      mutate({ action: 'set_active', id: item.id, is_active: !item.is_active },
        item.is_active ? 'Prestation désactivée.' : 'Prestation réactivée.');
    }

    add.addEventListener('click', () => openForm());
    retry.addEventListener('click', load);
    $('[data-ds-cancel]').addEventListener('click', closeForm);
    field('registration_mode').addEventListener('change', syncDuration);
    form.addEventListener('submit', event => {
      event.preventDefault();
      if (busy || !loaded || !form.reportValidity()) return;
      const payload = {
        action: 'save',
        id: field('id').value || null,
        name: field('name').value,
        description: field('description').value,
        registration_mode: field('registration_mode').value,
        duration_minutes: field('duration_minutes').value || null,
        daily_limit: field('daily_limit').value || null,
        is_public: field('is_public').checked
      };
      mutate(payload, 'Prestation enregistrée.', true);
    });
    await load();
  };
})();

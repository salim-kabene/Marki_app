<?php
// Le parent settings.php a vérifié les droits et fourni le contexte.
if (!($context['capabilities']['settings.manage_doctor'] ?? false)) {
    return;
}
?>
<section id="doctor-services-section" class="v1-card ds-card"
         data-doctor-id="<?= (int) $context['doctor_id'] ?>" aria-labelledby="doctor-services-title">
  <div class="v1-card__header ds-header">
    <div class="v1-section-title">
      <span class="v1-section-icon v1-section-icon--doctor" aria-hidden="true"><svg class="mk-icon"><use href="#mk-stethoscope"></use></svg></span>
      <h3 id="doctor-services-title">Mes prestations <?= settingsHelp('Mes prestations', 'Créez vos propres motifs de consultation et définissez leur mode d’inscription. Vous pourrez les modifier ou les désactiver à tout moment.') ?></h3>
      <p>Votre catalogue, à votre façon.</p>
    </div>
    <button type="button" class="v1-button v1-button--primary" data-ds-add disabled>
      <span aria-hidden="true">＋</span> Nouvelle prestation
    </button>
  </div>
  <div class="v1-message" role="status" aria-live="polite" data-ds-message></div>
  <p class="ds-note">Les modes, durées et limites configurés ici prépareront les futurs parcours de rendez-vous et d'inscription. Le QR actuel reste inchangé.</p>

  <form class="v1-form ds-form" data-ds-form hidden>
    <h4 data-ds-form-title>Nouvelle prestation</h4>
    <input type="hidden" name="id">
    <div class="ds-form-grid">
      <label class="v1-field ds-wide"><span>Nom de la prestation *</span>
        <input name="name" required maxlength="120" placeholder="Ex. Consultation, contrôle, soin…">
      </label>
      <label class="v1-field ds-wide"><span>Mode d'inscription *</span>
        <select name="registration_mode" required>
          <option value="walk_in">File d'attente uniquement</option>
          <option value="appointment">Rendez-vous uniquement</option>
          <option value="hybrid">File d'attente et rendez-vous</option>
          <option value="phone">Contacter le cabinet</option>
        </select>
      </label>
      <label class="v1-field"><span>Durée indicative (minutes)</span>
        <input name="duration_minutes" type="number" inputmode="numeric" min="5" max="480" step="1" placeholder="Ex. 30">
      </label>
      <label class="v1-field"><span>Limite quotidienne (facultatif)</span>
        <input name="daily_limit" type="number" inputmode="numeric" min="1" max="1000" step="1" placeholder="Sans limite">
      </label>
      <label class="v1-field ds-wide"><span>Description (facultative)</span>
        <textarea name="description" maxlength="500" rows="3" placeholder="Informations générales sur cette prestation"></textarea>
      </label>
      <label class="ds-visibility ds-wide">
        <input name="is_public" type="checkbox" checked>
        Prévoir l'affichage sur ma future fiche publique
      </label>
    </div>
    <div class="v1-form__actions ds-actions">
      <button type="button" class="v1-button v1-button--secondary" data-ds-cancel>Annuler</button>
      <button type="submit" class="v1-button v1-button--primary" data-ds-submit>Enregistrer</button>
    </div>
  </form>
  <div class="ds-empty" data-ds-empty hidden>
    <strong>Aucune prestation configurée</strong>
    <p>Commencez par ajouter un motif que vous proposez déjà à vos patients.</p>
  </div>
  <ul class="ds-list" data-ds-list aria-label="Prestations du médecin"></ul>
  <button type="button" class="v1-button v1-button--secondary" data-ds-retry hidden>Réessayer</button>
</section>

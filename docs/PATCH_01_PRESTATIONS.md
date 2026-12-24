# MARKII — Patch 01 : catalogue de prestations

Base du patch : main, commit `4f441c6ef34f56929bf0e16ab4a9ab91f845ed4d`.

## Périmètre

Paramètres → Mes prestations, uniquement pour médecin ou administrateur de structure. Catalogue propre à chaque médecin : nom, description, quatre modes (file d'attente, rendez-vous, les deux, téléphone), durée, limite journalière facultative, visibilité prévue. Modification et désactivation/réactivation, aucune suppression physique. La file existante, le QR, les rendez-vous et le planning ne changent pas ; ils seront intégrés dans des patches suivants. Durée requise pour les modes rendez-vous et hybride : 5 à 480 minutes. Limite facultative : 1 à 1000.

## Installation locale

1. Vérifier que Git est propre et que main contient la fusion #5.
2. Créer la branche `feature/01-doctor-services`, appliquer le patch.
3. Sauvegarder la base locale. Importer uniquement `database/migrations/2026_12_22_doctor_services.sql` dans la base de développement déjà configurée (phpMyAdmin > choisir la base > Importer). Ne pas réimporter un dump ni réinitialiser les patients existants.
4. Démarrer Apache/MySQL dans Laragon et utiliser MARKII comme d'habitude.
5. Se connecter avec un compte médecin ou admin, sélectionner un médecin, ouvrir Paramètres.

Pour une installation neuve, appliquer les migrations nécessaires, dont celle-ci, après le schéma de base. Ne pas employer ce patch en production avant la validation.

## Recette manuelle

- Créer « Consultation fictive » et « Contrôle fictif ». Tester les quatre modes.
- Vérifier que la durée est obligatoire avec rendez-vous ou hybride.
- Recharger la page ; les lignes doivent persister.
- Modifier, désactiver et réactiver. Aucune suppression définitive.
- Vérifier qu'un doublon et des valeurs hors limites sont refusés.
- Changer de médecin et confirmer l'isolation. Tester deux cabinets distincts.
- Un compte secrétaire ne doit pas accéder à l'API de gestion, même en appel direct.
- En changeant de médecin dans un autre onglet, une requête depuis l'ancien contexte doit être refusée.
- Vérifier la file d'attente et l'inscription QR actuelles, qui ne doivent pas avoir changé.
- Vérifier la lisibilité et les contrôles au clavier sur desktop et mobile.

## Vérification du repository

```bash
php tools/scripts/test_doctor_services.php --local-test
```

Le test utilise des tables temporaires MySQL/MariaDB avec des données fictives. Il ne modifie pas les tables permanentes. La permission CREATE TEMPORARY TABLES est nécessaire. Il ne remplace pas les tests HTTP, CSRF et rôles.

## Suite

Patch 02 : disponibilités du médecin, horaires et exceptions, puis planning/rendez-vous et fiche publique.

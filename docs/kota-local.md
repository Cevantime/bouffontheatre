# Essayer la diffusion Kota en local

`scripts/kota-local.sh` monte un banc d'essai complet sur cette machine, sans toucher à la base de développement ni à
aucune vraie plateforme :

| Quoi | Où | Détail |
|---|---|---|
| Le site (copie) | http://127.0.0.1:8002 | base MySQL `bouffontheatre_kota_local`, **copie** de `bouffontheatre` (migrations jouées dessus) |
| Kota | http://127.0.0.1:8001 | base MySQL `kota_local`, mode dev, avec son worker (`messenger:consume async`) |
| Plateformes de Kota | | « Site du théâtre » (le vrai connecteur, branché sur la copie du site) et deux plateformes de démonstration |

Les deux plateformes de démonstration n'existent qu'en développement (`DemoConnector` dans Kota) et ne sortent pas de la machine :

- **Démo prête** : le spectacle y est créé, puis « validé » 20 secondes plus tard (état *en attente de validation*, puis *en ligne* avec une adresse), comme une plateforme qui modère.
- **Démo exigeant une catégorie** : refuse le spectacle tant qu'il n'a pas de catégorie, ce que le site ne fournit pas. C'est l'état *à compléter*.

## Utilisation

```bash
scripts/kota-local.sh up       # prépare (au besoin) puis démarre
scripts/kota-local.sh status
scripts/kota-local.sh down
scripts/kota-local.sh reset    # repart de zéro : nouvelle copie du site, nouvelle base de Kota
```

Prérequis : MySQL local (`root` sans mot de passe ; sinon `KOTA_LOCAL_MYSQL_ARGS="-uuser -pmotdepasse"` et
`MYSQL_USER`/`MYSQL_PASSWORD`), PHP, et Kota dans `~/Dev/Quotas` (ou `KOTA_DIR=...`). Les journaux sont dans
`var/kota-local/*.log`.

Connexions : site `admin@bouffon.com` / `sandbox` ; Kota `admin@bouffon.local` / `sandbox`.

## Parcours à essayer

1. Les séances des spectacles de la copie sont toutes passées : ajoutez-en une à venir à un spectacle (par l'admin, ou
   `POST /api/quotas/performances` avec le jeton de `var/kota-local/secrets.env`). Le spectacle 19 (« Mon nouveau
   spectacle », workflow 30) est un bon candidat.
2. Ouvrez le workflow : http://127.0.0.1:8002/admin/app/workflow/edit/30, étape **Diffusion et liens de réservation**.
3. « Vérifier le spectacle dans Kota » crée le spectacle dans Kota (une seule fois) avec ses séances à venir, puis liste
   les plateformes.
4. Cochez « Démo prête », puis « Diffuser » : Kota crée le spectacle puis ses séances en tâche de fond. Le site est
   prévenu par webhook (état *en attente de validation*). Après 20 s, « Actualiser » : état *en ligne* et lien de
   réservation créé.
5. Cochez en plus la plateforme qui exige une catégorie : le bouton « Diffuser » reste inactif. Renseignez la catégorie
   du spectacle dans Kota, puis « Actualiser » : elle devient prête.

Les plateformes de démonstration gardent leur état dans `~/Dev/Quotas/var/demo-platform-*.json` ; `reset` les efface.

## Le contrat d'API, à la main

```bash
. var/kota-local/secrets.env
curl -H "Authorization: Bearer $TOKEN" http://127.0.0.1:8001/api/v1/shows/1/diffusion
```

Le détail des routes est dans `~/Dev/Quotas/docs/api.md` (« Diffuser un spectacle »).

## Ce que le banc d'essai ne couvre pas

Billetreduc et TicketNunc : la création y est réelle et n'est pas rejouée ici. Pour Billetreduc, l'événement est en
ligne quand `billetreduc.com/{id}/evt.htm` répond 200 (404 ou 410 avant sa validation).

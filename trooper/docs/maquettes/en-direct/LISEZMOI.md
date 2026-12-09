# Maquette — « En direct » au back office de Troop

09/12/2026, Sam : « rajouter dans le admin de Trooper le visuel de où en est le prompt, et aussi pour chaque shop que son
prompt est en live ».

- `avant.png` : le back office tel qu'il est (Suivi › Activité : une liste, l'état en mots, rien en direct).
- `apres.png` : la section proposée, Suivi › **En direct**, relue toutes les 3 s — **validée** (Sam, 09/12/2026 : « ok code-le et push online »), codée dans `src/direct.php` et la section `direct` d'`admin/admin.js`.
  - Les prompts en cours (PDG, consultants, franchisés) : la question, qui, le poste ; les étapes Reçu → Contexte → Claude
    réfléchit → Outils → Réponse → Voix, celle de maintenant en rubis ; ce qu'il fait (l'outil et sa route), les outils
    d'avant et leur durée, le tour ; le chrono, le modèle, les jetons et le coût jusqu'ici ; les sous-agents et leur %.
  - Les boutiques : une ligne par boutique (point vert « en live » quand Troop traite sa demande), ce qu'elle demande
    (Créer un post, Audit Google…), où en est le prompt, depuis quand, la dernière phrase de Troop, le budget montré.
- `apres.html` : le fragment ; `code.cjs` : les deux captures (SQLite, faux ERP, vraie page) —
  `node trooper/docs/maquettes/en-direct/code.cjs`.

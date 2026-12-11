---
titel: Kluis voor gevoelige velden in de nieuwe stack
---

## Changelog
- Nieuwe stack: kluis in `backend/app/Support/Vault/` in het formaat van de huidige app (`v2.<sleutel-id>.<iv>.<tag>.<data>`,
  AES-256-GCM, verplichte context per record en kolom, afgeleide sleutels met HKDF). Eloquent-cast `SealedJson` voor
  blokken met bijzondere gegevens, `SealedColumns` en `VaultRotator` voor sleutelrotatie. Sleutels via
  `config/vault.php` (`AVANTA_MASTER_KEY`, `AVANTA_MASTER_KEY_FILE`, `AVANTA_MASTER_KEY_PREVIOUS`). Sleutelbeleid in
  `docs/beveiliging/SLEUTELBELEID.md` (fase 2.B1, deel 1).

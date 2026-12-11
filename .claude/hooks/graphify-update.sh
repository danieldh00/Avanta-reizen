#!/usr/bin/env bash
# PostToolUse: werkt de code-graph (Graphify) na een bewerking op de achtergrond bij, zodat `graphify def|callers`
# tijdens de sessie actueel blijft. Alleen als graphify er is en de graaf al bestaat (SessionStart-hook
# graphify-start.sh); nooit in CI. Blokkeert Claude nooit: draait los op de achtergrond en meldt geen fouten.
[ -n "$GITHUB_ACTIONS" ] && exit 0
cd "${CLAUDE_PROJECT_DIR:-.}" || exit 0
[ -d graphify-out ] || exit 0
command -v graphify >/dev/null 2>&1 || exit 0
# Eén bijwerking tegelijk: loopt er al een, dan slaat deze over (de lopende ziet de bewerking meestal ook).
if command -v flock >/dev/null 2>&1; then
  ( flock -n 9 || exit 0; graphify update . >/dev/null 2>&1 ) 9>graphify-out/.update.lock >/dev/null 2>&1 &
else
  ( graphify update . >/dev/null 2>&1 ) >/dev/null 2>&1 &
fi
exit 0

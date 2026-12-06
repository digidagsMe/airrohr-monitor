#!/bin/bash
#
# airrohr-mac-restore.sh
#
# Stellt die WLAN-Konfiguration wieder her, die vor dem Aufruf von
# airrohr-mac-offline.sh aktiv war (in der Regel: DHCP + automatischer DNS).
#
# Aufruf: sudo ./airrohr-mac-restore.sh
#
set -euo pipefail

BACKUP_DIR="${SUDO_USER:+/Users/$SUDO_USER}"
BACKUP_DIR="${BACKUP_DIR:-$HOME}"
BACKUP_FILE="$BACKUP_DIR/.airrohr-net-backup.conf"

if [[ $EUID -ne 0 ]]; then
  echo "FEHLER: Bitte mit sudo starten:  sudo $0" >&2
  exit 1
fi

# --- WLAN-Dienst ermitteln (Fallback, falls keine Sicherung da ist) -------

detect_service() {
  local dev
  dev="$(networksetup -listallhardwareports \
    | awk '/^Hardware Port: (Wi-Fi|WLAN|AirPort)/{getline; print $2; exit}')"
  [[ -z "$dev" ]] && return 1
  networksetup -listnetworkserviceorder \
    | grep -B1 "Device: ${dev})" \
    | head -n1 \
    | sed -E 's/^\([0-9]+\) //'
}

if [[ -f "$BACKUP_FILE" ]]; then
  # shellcheck disable=SC1090
  source "$BACKUP_FILE"
  echo "Sicherung gefunden: $BACKUP_FILE"
  echo "Wiederherzustellender Modus: $MODE"
else
  echo "WARNUNG: Keine Sicherung gefunden ($BACKUP_FILE)."
  echo "         Es wird der macOS-Standard gesetzt: DHCP + automatischer DNS."
  SVC="$(detect_service || true)"
  MODE="dhcp"
  OLD_DNS=""
  OLD_SEARCH=""
fi

if [[ -z "${SVC:-}" ]]; then
  echo "FEHLER: WLAN-Netzwerkdienst nicht ermittelbar." >&2
  exit 1
fi

echo "WLAN-Dienst: $SVC"
echo

# --- Wiederherstellen -----------------------------------------------------

if [[ "$MODE" == "manual" && -n "${OLD_IP:-}" && -n "${OLD_ROUTER:-}" ]]; then
  echo "-> Stelle manuelle Konfiguration wieder her ($OLD_IP / $OLD_MASK via $OLD_ROUTER) ..."
  networksetup -setmanual "$SVC" "$OLD_IP" "$OLD_MASK" "$OLD_ROUTER"
else
  echo "-> Schalte auf DHCP ..."
  networksetup -setdhcp "$SVC"
fi

if [[ -n "${OLD_DNS:-}" ]]; then
  echo "-> Stelle DNS-Server wieder her: $OLD_DNS"
  # shellcheck disable=SC2086
  networksetup -setdnsservers "$SVC" $OLD_DNS
else
  echo "-> DNS wieder automatisch (vom DHCP) ..."
  networksetup -setdnsservers "$SVC" Empty
fi

if [[ -n "${OLD_SEARCH:-}" ]]; then
  echo "-> Stelle Suchdomains wieder her: $OLD_SEARCH"
  # shellcheck disable=SC2086
  networksetup -setsearchdomains "$SVC" $OLD_SEARCH
else
  networksetup -setsearchdomains "$SVC" Empty
fi

echo "-> Aktiviere IPv6 (automatisch) ..."
networksetup -setv6automatic "$SVC"

echo "-> Erneuere DHCP-Lease ..."
ipconfig set "$(networksetup -listallhardwareports \
  | awk '/^Hardware Port: (Wi-Fi|WLAN|AirPort)/{getline; print $2; exit}')" \
  DHCP >/dev/null 2>&1 || true

sleep 4

# --- Kontrolle ------------------------------------------------------------

echo
echo "================ KONTROLLE ================"
networksetup -getinfo "$SVC" | sed 's/^/  /'
echo
echo "  DNS-Server:"
networksetup -getdnsservers "$SVC" | sed 's/^/    /'
echo
echo "  Default-Route:"
netstat -rn -f inet | awk '$1=="default"{print "    " $0}' || echo "    (keine)"
echo

printf "  Test Internet (1.1.1.1)   : "
ping -c1 -W2000 1.1.1.1 >/dev/null 2>&1 \
  && echo "erreichbar" || echo "nicht erreichbar"

printf "  Test DNS (example.com)    : "
if command -v dig >/dev/null 2>&1; then
  dig +short +time=2 +tries=1 example.com >/dev/null 2>&1 \
    && echo "funktioniert" || echo "keine Aufloesung"
else
  ping -c1 -W2000 example.com >/dev/null 2>&1 \
    && echo "funktioniert" || echo "keine Aufloesung"
fi
echo "==========================================="
echo

if [[ -f "$BACKUP_FILE" ]]; then
  rm -f "$BACKUP_FILE"
  echo "Sicherungsdatei entfernt."
fi

echo
echo "HINWEIS: Wenn du wieder in deinem normalen WLAN (z. B. FRITZ!Box)"
echo "         sein willst, waehle das Netz oben in der Menueleiste aus."

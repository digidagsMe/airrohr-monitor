#!/bin/bash
#
# airrohr-mac-offline.sh
#
# Konfiguriert das WLAN dieses Macs so, dass er im Mercusys-WLAN NUR das
# lokale Subnetz erreichen kann - kein Gateway, kein DNS, kein IPv6.
# Damit kann kein einziges Byte ueber die 1NCE-LTE-Verbindung gehen,
# waehrend du die Router-Oberflaeche (192.168.1.1) und die Sensor-
# Oberflaeche (192.168.1.173) bedienst.
#
# Der vorherige Zustand wird gesichert und kann mit
# airrohr-mac-restore.sh wiederhergestellt werden.
#
# Aufruf:   sudo ./airrohr-mac-offline.sh
# Optional: sudo ./airrohr-mac-offline.sh 192.168.1.50 255.255.255.0
#
set -euo pipefail

MY_IP="${1:-192.168.1.50}"
NETMASK="${2:-255.255.255.0}"

BACKUP_DIR="${SUDO_USER:+/Users/$SUDO_USER}"
BACKUP_DIR="${BACKUP_DIR:-$HOME}"
BACKUP_FILE="$BACKUP_DIR/.airrohr-net-backup.conf"

# --- Vorbedingungen -------------------------------------------------------

if [[ $EUID -ne 0 ]]; then
  echo "FEHLER: Bitte mit sudo starten:  sudo $0" >&2
  exit 1
fi

# --- WLAN-Dienst ermitteln (heisst je nach Sprache "Wi-Fi" oder "WLAN") ----

WIFI_DEV="$(networksetup -listallhardwareports \
  | awk '/^Hardware Port: (Wi-Fi|WLAN|AirPort)/{getline; print $2; exit}')"

if [[ -z "${WIFI_DEV:-}" ]]; then
  echo "FEHLER: Kein WLAN-Interface gefunden." >&2
  exit 1
fi

SVC="$(networksetup -listnetworkserviceorder \
  | grep -B1 "Device: ${WIFI_DEV})" \
  | head -n1 \
  | sed -E 's/^\([0-9]+\) //')"

if [[ -z "${SVC:-}" ]]; then
  echo "FEHLER: Kein WLAN-Netzwerkdienst zu Interface ${WIFI_DEV} gefunden." >&2
  exit 1
fi

echo "WLAN-Dienst : $SVC  (Interface $WIFI_DEV)"
echo "Ziel-IP     : $MY_IP / $NETMASK"
echo

# --- Aktuellen Zustand sichern -------------------------------------------

if [[ -f "$BACKUP_FILE" ]]; then
  echo "HINWEIS: Es existiert bereits eine Sicherung ($BACKUP_FILE)."
  echo "         Sie wird NICHT ueberschrieben, damit der Ursprungszustand"
  echo "         erhalten bleibt. Weiter mit der Umstellung."
  echo
else
  INFO="$(networksetup -getinfo "$SVC")"
  DNS="$(networksetup -getdnsservers "$SVC" || true)"
  SEARCH="$(networksetup -getsearchdomains "$SVC" || true)"

  if grep -q "^Manual Configuration" <<<"$INFO"; then
    MODE="manual"
  else
    MODE="dhcp"
  fi

  OLD_IP="$(awk -F': ' '/^IP address:/{print $2; exit}'      <<<"$INFO")"
  OLD_MASK="$(awk -F': ' '/^Subnet mask:/{print $2; exit}'   <<<"$INFO")"
  OLD_ROUTER="$(awk -F': ' '/^Router:/{print $2; exit}'      <<<"$INFO")"

  # "There aren't any ..." bedeutet: nichts gesetzt
  grep -q "aren't any" <<<"$DNS"    && DNS=""
  grep -q "aren't any" <<<"$SEARCH" && SEARCH=""

  {
    echo "# Sicherung der WLAN-Konfiguration vor airrohr-mac-offline.sh"
    echo "# erstellt: $(date '+%Y-%m-%d %H:%M:%S')"
    echo "SVC=$(printf '%q' "$SVC")"
    echo "MODE=$(printf '%q' "$MODE")"
    echo "OLD_IP=$(printf '%q' "${OLD_IP:-}")"
    echo "OLD_MASK=$(printf '%q' "${OLD_MASK:-}")"
    echo "OLD_ROUTER=$(printf '%q' "${OLD_ROUTER:-}")"
    echo "OLD_DNS=$(printf '%q' "$(tr '\n' ' ' <<<"$DNS")")"
    echo "OLD_SEARCH=$(printf '%q' "$(tr '\n' ' ' <<<"$SEARCH")")"
  } > "$BACKUP_FILE"

  [[ -n "${SUDO_USER:-}" ]] && chown "$SUDO_USER" "$BACKUP_FILE"
  chmod 600 "$BACKUP_FILE"

  echo "Sicherung geschrieben: $BACKUP_FILE  (Modus vorher: $MODE)"
  echo
fi

# --- Umstellen ------------------------------------------------------------

# Trick: Als "Router" wird die eigene IP eingetragen. networksetup verlangt
# zwingend einen Gateway-Wert, aber ein Gateway das auf einen selbst zeigt
# kann keine Pakete weiterleiten -> kein Weg ins Internet.
echo "-> Setze manuelle IP ohne nutzbares Gateway ..."
networksetup -setmanual "$SVC" "$MY_IP" "$NETMASK" "$MY_IP"

echo "-> Entferne DNS-Server ..."
networksetup -setdnsservers "$SVC" Empty

echo "-> Entferne Suchdomains ..."
networksetup -setsearchdomains "$SVC" Empty

echo "-> Deaktiviere IPv6 ..."
networksetup -setv6off "$SVC"

# Zur Sicherheit noch verbliebene Default-Routen loeschen
echo "-> Loesche verbliebene Default-Routen ..."
for _ in 1 2 3; do
  route -n delete -inet default >/dev/null 2>&1 || break
done

sleep 2

# --- Kontrolle ------------------------------------------------------------

echo
echo "================ KONTROLLE ================"
networksetup -getinfo "$SVC" | sed 's/^/  /'
echo
echo "  Default-Route (sollte leer sein oder auf $MY_IP zeigen):"
netstat -rn -f inet | awk '$1=="default"{print "    " $0}' || true
echo

printf "  Test Internet (1.1.1.1) : "
if ping -c1 -W1000 1.1.1.1 >/dev/null 2>&1; then
  echo "ERREICHBAR  <-- ACHTUNG, noch nicht dicht!"
  echo
  echo "  Pruefe, ob noch ein anderes Interface (Ethernet, USB, iPhone-"
  echo "  Tethering) aktiv ist und schalte es ab."
else
  echo "nicht erreichbar  (so soll es sein)"
fi

printf "  Test Router  (192.168.1.1)   : "
ping -c1 -W1000 192.168.1.1 >/dev/null 2>&1 \
  && echo "erreichbar" || echo "nicht erreichbar (WLAN verbunden?)"

printf "  Test Sensor  (192.168.1.173) : "
ping -c1 -W1000 192.168.1.173 >/dev/null 2>&1 \
  && echo "erreichbar" || echo "nicht erreichbar"

echo "==========================================="
echo
echo "Fertig. Du kannst jetzt gefahrlos oeffnen:"
echo "  Router : http://192.168.1.1"
echo "  Sensor : http://192.168.1.173"
echo
echo "Danach zuruecksetzen mit:  sudo ./airrohr-mac-restore.sh"

# Mac-Werkzeuge

Hilfsskripte für die Wartung der Station vor Ort. Sie laufen auf dem Mac,
nicht auf dem Webspace, und werden **nicht** hochgeladen (siehe `exclude`
in `.github/workflows/deploy.yml`).

## airrohr-mac-offline.sh / airrohr-mac-restore.sh

Erlaubt es, sich mit dem Mac ins WLAN des Mercusys-LTE-Routers einzuwählen,
ohne Datenvolumen der 1NCE-SIM zu verbrauchen.

`airrohr-mac-offline.sh` gibt dem WLAN eine feste IP **ohne Gateway, DNS
und IPv6**. Der Mac erreicht dann nur noch das lokale Netz – also die
Router-Oberfläche (`192.168.1.1`) und den Sensor (`192.168.1.173`) –, aber
nichts im Internet. Der vorherige Zustand wird in
`~/.airrohr-net-backup.conf` gesichert.

`airrohr-mac-restore.sh` stellt diesen Zustand wieder her.

```bash
sudo ./airrohr-mac-offline.sh      # vor der Wartung
# ... Router und Sensor im Browser bedienen ...
sudo ./airrohr-mac-restore.sh      # danach
```

Optional mit eigener IP: `sudo ./airrohr-mac-offline.sh 192.168.1.60 255.255.255.0`

Stand August 2026, bisher nicht im Einsatz getestet.

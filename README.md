# Heizkoerpersteuerung

IP-Symcon-PHP-Bibliothek für KNX-Betriebsarten und über RequestAction schaltbare Thermostat-Sollwerte, z. B. Zigbee2MQTT. Version 0.1 ist eine Testversion. Pro Raum oder gemeinsam geschalteter Gruppe wird eine Instanz angelegt.

## Installation und Probelauf

1. In der Symcon-Modulverwaltung als Git-Bibliothek hinzufügen. URL `https://github.com/bresden5/Heizkoerpersteuerung.git`, Branch `main`.
2. Instanz **Heizkörpersteuerung für KNX und MQTT** anlegen. Als Ziel die reale Gerätevariable mit Aktion wählen. KNX erwartet eine ganzzahlige HVAC-Betriebsart (0 bis 4), MQTT eine Gleitkommazahl in °C (5 bis 35). Geräteprofil und zulässige Werte vorher prüfen.
3. Optional die boolesche Variable **Geplante Abwesenheit** aus Calendar Control auswählen. Für getrennte Wohnungen können unterschiedliche boolesche Variablen verwendet werden. Für KNX die Urlaubsbetriebsart und für Thermostate die Urlaubstemperatur prüfen.
4. Gerätebefehle zunächst gesperrt lassen. Über ein separates Testskript mit der tatsächlichen Instanz-ID einen Planwert senden, z. B. `HKST_Plan(12345, 21.5);`. Die Variablen **Meldung** und **Urlaub angefordert** kontrollieren. Testwerte werden beim Freigeben verworfen.
5. Die bisherigen Aktionen sichern. Erst außerhalb eines Urlaubs für einen Raum den Versand freigeben, den aktuell gewünschten Planwert senden und die Rückmeldung des Geräts prüfen. Anschließend die zugehörigen Planaktionen wie unten umstellen. Den manuellen Urlaub mit einem Planwechsel und anschließender Rückkehr erproben.

**Wichtig** Die Bibliothek ändert keine Skripte oder Ereignisse. Erst über HKST_Plan geleitete Befehle werden erfasst. Direkte Aktionen auf das Gerät, zentrale Gruppenadressen und lokale Thermostatzeitpläne können den Urlaub überschreiben. Niemals Sicherheitsfunktionen wie Frostschutz über die Urlaubslogik führen.

## Bestehende Automationen anbinden

Alle IDs sind Beispiele. Für dasselbe Gerät immer dieselbe Modulinstanz ansprechen. Die normalen Zeitereignisse und Wochenpläne auch im Urlaub weiterlaufen lassen, damit der jüngste Planwert bekannt bleibt.

### KNX

Im vorhandenen Komfortskript den bisherigen Geräteaufruf durch folgenden Aufruf ersetzen. Im Nachtskript entsprechend den Wert 3 verwenden. Die Auslöser und saisonalen Bedingungen bleiben erhalten.

```php
<?php
if (!HKST_Plan(12345, 1)) {
    IPS_LogMessage('Heizung', 'Komfortanforderung prüfen');
}
```

### MQTT

Im vorhandenen Wochenplan für Tag und Nacht jeweils eine PHP-Aktion hinterlegen, die den passenden Sollwert aus der bisherigen Tag- bzw. Nachtvariable liest. Alternativ je ein PHP-Skript ausführen lassen. Die Zeiten bleiben erhalten. Den direkten Geräteaufruf in der jeweiligen Aktion ersetzen. Die Aktionsskripte zur Bearbeitung der Temperaturvariablen bleiben bestehen.

```php
<?php
// Tag. Für Nacht die entsprechende andere Quellvariable einsetzen.
if (!HKST_Plan(23456, GetValue(34567))) {
    IPS_LogMessage('Heizung', 'Temperaturanforderung prüfen');
}
```

## Betriebsverhalten

- Kalender **oder** manueller Schalter aktiv bedeutet Urlaub. Der manuelle Schalter hebt einen aktiven Kalenderzeitraum nicht auf.
- Beim Eintritt wird einmal der Urlaubswert gesendet. Währenddessen speichert die Instanz neue Planwerte persistent. Bei Rückkehr sendet sie den letzten gültigen Planwert. Liegt noch keiner vor, dient der beim Eintritt gelesene Gerätewert als Ersatz. Es gibt keine nachträgliche Berechnung verpasster Schaltpunkte, etwa nach einem Serverausfall.
- Die Instanz reagiert auf Kalenderaktualisierungen und prüft zusätzlich jede Minute. Auch `HKST_Sync(12345);` stößt die Prüfung an. Fehlgeschlagene Geräteaktionen werden erneut versucht. Ein erfolgreicher Aufruf bestätigt keine physische Geräteänderung.
- Gesperrter Versand verhindert auch die Rückstellung. Vor Zielwechsel, Deaktivierung oder Löschen Urlaub beenden und Gerätewert prüfen. Zum Rückbau danach die gesicherten Originalaktionen wiederherstellen.
- Der Testbetrieb leitet keine Befehle weiter. Bereits umgestellte Planaktionen erreichen bei gesperrtem Versand das Gerät nicht.

## Entwicklung

`php tests/run.php` prüft die Steuerlogik mit simulierten Symcon-Funktionen. Ein Test in der Symcon-Laufzeit mit realen Geräten steht aus.

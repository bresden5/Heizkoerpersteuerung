# Heizkoerpersteuerung

IP-Symcon-PHP-Bibliothek für KNX-Betriebsarten und über RequestAction schaltbare Thermostat-Sollwerte, z. B. Zigbee2MQTT. Version 0.2 ist eine Testversion. Pro Raum oder gemeinsam geschalteter Gruppe wird eine Instanz angelegt.

## Update von 0.1 und Wochenpläne

Über die Modulverwaltung die Bibliothek von GitHub aktualisieren. Beide neuen Optionen sind zunächst ausgeschaltet. Bestehende Gerätefreigaben, Skripte und Ereignisse bleiben erhalten. Die Installation allein legt keine Wochenpläne an.

1. In der Rauminstanz **Fehlende Wochenpläne anlegen** anklicken. Die beiden nativen Symcon-Wochenpläne erscheinen direkt unter der Instanz. Nochmals klicken ergänzt nur fehlende Pläne.
2. In der Verwaltungskonsole oder der Visualisierung die Schaltzeiten der beiden Wochenpläne pro Wochentag bearbeiten. Weitere Wechsel zwischen Tag und Nacht sind möglich. Die Aktionen **Tag** (1) und **Nacht** (2), deren PHP-Code und die Objekt-Idents beibehalten. Beide Ereignisse aktiv und ohne Zusatzbedingungen lassen. Die Instanz wählt den gültigen Plan aus.
3. In der Instanz unter **Wochenplan Normalbetrieb** und **Wochenplan Urlaub** die jeweiligen Tag- und Nachtwerte einstellen. Bei MQTT gelten die Temperaturen, bei KNX die Betriebsarten. Die Tabellenwerte sind editierbare Beispiele.

| Wochenplan | Tag | Nacht | MQTT Tag / Nacht | KNX Tag / Nacht |
|---|---|---|---|---|
| Normal Mo–Fr | 06–22 Uhr | übrige Zeit | 21 / 18 °C | Komfort / Nacht |
| Normal Sa–So | 08–22 Uhr | übrige Zeit | 21 / 18 °C | Komfort / Nacht |
| Urlaub täglich | 09–18 Uhr | übrige Zeit | 17 / 16 °C | Standby / Nacht |

4. In der Kerninstanz **Kalender** den Urlaubszeitraum als **Geplante Abwesenheit** eintragen. Dieselbe boolesche Variable in allen teilnehmenden Räumen wählen. Alternativ dient **Urlaub manuell** zum Testen. Der Kalender bestimmt Beginn und Ende, der Wochenplan bestimmt die Heizzeiten innerhalb des Zeitraums.
5. Die Option **Internen Wochenplan verwenden** in jedem gewünschten Abschnitt einzeln aktivieren. Bei freigegebenem Versand kann das Speichern sofort einen Gerätebefehl auslösen. Zuerst in einer neuen Instanz mit gesperrtem Versand testen. Bei bereits produktiv eingesetzten Instanzen den laufenden Betrieb berücksichtigen.

| Normalplan | Urlaubsplan | Verhalten |
|---|---|---|
| aus | aus | Externe Planbefehle und konstanter Urlaubswert wie in 0.1 |
| aus | ein | Bestehende Skripte über HKST_Plan und eigener Urlaubswochenplan |
| ein | aus | Eigener Normalwochenplan und konstanter Urlaubswert |
| ein | ein | Zwei separate Wochenpläne, keine externen Planbefehle |

**Bei internem Normalplan** die bisherigen Zeitaktionen für dieses Gerät sichern und vor Freigabe ablösen. Auch saisonale Ereignisse prüfen, die alte Pläne wieder aktivieren könnten. Es findet kein automatischer Import statt. HKST_Plan wird bei internem Normalplan abgewiesen. Direkte Gerätebefehle umgehen die Instanz.

**Bei externem Normalplan** die bisherige Steuerung wie unten über HKST_Plan einbinden. Reine Direktzugriffe auf KNX oder MQTT werden auch durch den Urlaubsplan nicht blockiert.

Interne Pläne werden beim Umschalten, Start und bei der regelmäßigen Prüfung anhand der lokalen Symcon-Uhrzeit ausgewertet. Es gilt der letzte Schaltpunkt, gegebenenfalls aus der Vorwoche. Änderungen am Plan werden spätestens bei der nächsten Minutenprüfung berücksichtigt. Fehlende, leere oder deaktivierte benötigte Pläne erzeugen eine Fehlermeldung. Es wird dann kein neuer Stellbefehl gesendet.

## Installation und Probelauf

1. In der Symcon-Modulverwaltung als Git-Bibliothek hinzufügen. URL `https://github.com/bresden5/Heizkoerpersteuerung.git`, Branch `main`.
2. Instanz **Heizkörpersteuerung für KNX und MQTT** anlegen. Als Ziel die reale Gerätevariable mit Aktion wählen. KNX erwartet eine ganzzahlige HVAC-Betriebsart (0 bis 4), MQTT eine Gleitkommazahl in °C (5 bis 35). Geräteprofil und zulässige Werte vorher prüfen.
3. Optional die boolesche Variable **Geplante Abwesenheit** aus Calendar Control auswählen. Für getrennte Wohnungen können unterschiedliche boolesche Variablen verwendet werden. Für KNX die Urlaubsbetriebsart und für Thermostate die Urlaubstemperatur prüfen.
4. Gerätebefehle zunächst gesperrt lassen. Über ein separates Testskript mit der tatsächlichen Instanz-ID einen Planwert senden, z. B. `HKST_Plan(12345, 21.5);`. Die Variablen **Meldung** und **Urlaub angefordert** kontrollieren. Testwerte werden beim Freigeben verworfen.
5. Die bisherigen Aktionen sichern. Erst außerhalb eines Urlaubs für einen Raum den Versand freigeben, den aktuell gewünschten Planwert senden und die Rückmeldung des Geräts prüfen. Anschließend die zugehörigen Planaktionen wie unten umstellen. Den manuellen Urlaub mit einem Planwechsel und anschließender Rückkehr erproben.

**Wichtig** Die Bibliothek ändert keine Skripte oder Ereignisse. Erst über HKST_Plan geleitete Befehle werden erfasst. Direkte Aktionen auf das Gerät, zentrale Gruppenadressen und lokale Thermostatzeitpläne können den Urlaub überschreiben. Niemals Sicherheitsfunktionen wie Frostschutz über die Urlaubslogik führen.

## Bestehende Automationen bei externem Normalplan anbinden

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
- Beim Eintritt wird der Urlaubswert gesendet. Ein interner Urlaubsplan aktualisiert ihn bei Phasenwechseln. Bei externem Normalplan speichert die Instanz währenddessen neue Planwerte persistent. Bei Rückkehr gilt der aktuell berechnete interne Normalwert oder der letzte gültige externe Planwert. Liegt noch keiner vor, dient der beim Eintritt gelesene Gerätewert als Ersatz. Bei externen Planbefehlen gibt es keine nachträgliche Berechnung verpasster Schaltpunkte, etwa nach einem Serverausfall.
- Die Instanz reagiert auf Kalenderaktualisierungen und prüft zusätzlich jede Minute. Auch `HKST_Sync(12345);` stößt die Prüfung an. Fehlgeschlagene Geräteaktionen werden erneut versucht. Ein erfolgreicher Aufruf bestätigt keine physische Geräteänderung.
- Gesperrter Versand verhindert auch die Rückstellung. Vor Zielwechsel, Deaktivierung oder Löschen Urlaub beenden und Gerätewert prüfen. Zum Rückbau danach die gesicherten Originalaktionen wiederherstellen.
- Der Testbetrieb leitet keine Befehle weiter. Bereits umgestellte Planaktionen erreichen bei gesperrtem Versand das Gerät nicht.

## Entwicklung

`php tests/run.php` prüft die Steuerlogik mit simulierten Symcon-Funktionen. Ein Test in der Symcon-Laufzeit mit realen Geräten steht aus.

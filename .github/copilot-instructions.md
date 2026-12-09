# Workspace context

## Wedstrijdplanning en communicatie

- Lees bij planning-, queue- en schedulerwerk de
  [communicatiestroom wedstrijdplanning](../../../../Projects/planning-old/sports-scheduler-api/README.md#communicatiestroom-wedstrijdplanning).
  Deze link volgt de huidige lokale workspace-indeling met losse repositories.
  Het bevat het overzicht met gebruiker/cron als triggers, het detaildiagram,
  API-calls, queues en de op 2026-10-28 gecontroleerde productiecrontaken.
- Sports-scheduler berekent herbruikbare planningen. FCToernooi haalt die via
  HTTP op en zet ze om naar concrete wedstrijden. Beide queueconsumers worden
  op productie iedere vijf minuten gestart; een gereed berekeningsresultaat
  betekent nog niet dat de wedstrijden in FCToernooi zijn opgeslagen.
- Gebruik voor CLI-loglevels namen zoals `Info`, niet `200`: de huidige
  `App\Command` gebruikt `Monolog\Level::fromName()`.
- Volg bij vastgelopen productieplanningen de
  [herstelprocedure](../../../../Projects/planning-old/sports-scheduler-api/README.md#herstelprocedure-planning-blijft-in-de-wachtrij).
  Controleer eerst inputstatus, queues, workers en de Memcached-wachtlijst.
  TournamentIds, competitionIds en Scheduler-inputIds zijn verschillend.
  Vraag toestemming voor gerichte productie-mutaties; gebruik het bestaande
  `app:recalculate-inputs` en de `CacheService`, geen directe SQL-updates.
  Verifieer werkelijk opgeslagen wedstrijden per toernooi en ronde.

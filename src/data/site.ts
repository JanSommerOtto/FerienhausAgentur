// Zentrale Firmendaten – hier einmal pflegen, überall auf der Seite aktuell.
// TODO: Platzhalter in <spitzen Klammern> durch echte Angaben ersetzen.

export const site = {
  name: 'SchleiAgentur',
  claim: 'Ferienhausagentur an der Schlei',
  url: 'https://www.schleiagentur.de',
  gaesteUrl: 'https://www.schleiblick.de',

  telefon: '04642 921422',
  telefonLink: 'tel:+494642921422',
  email: '<info@schleiagentur.de>',

  strasse: 'Dorfstraße 17',
  plz: '24407',
  ort: 'Rabenkirchen-Faulück',

  ansprechperson: 'Jan Sommer (geb. Otto)',
  rolle: 'Ihr Ansprechpartner für Eigentümer',

  buerozeiten: '8–12 Uhr (Verwaltung)',
  notfallHinweis:
    'Im Notfall sind wir auch außerhalb der Bürozeiten erreichbar – dann meist direkt bei unseren Objekten.',

  partnerin: 'Nadine Sommer',

  objekte: 65,

  // Spamschutz (mCaptcha, selbst gehostet bei 2sm.de)
  // TODO: Sitekey im mCaptcha-Dashboard anlegen und hier eintragen.
  // Der Sitekey ist öffentlich. Das Account-Secret gehört NICHT hierher (siehe anfrage-config.php).
  mcaptcha: {
    instanz: 'https://captcha.2sm.de',
    sitekey: '<SITEKEY>',
  },

  // Rechtliche Angaben (Impressum / Datenschutz)
  firma: 'Jan Otto UG (haftungsbeschränkt)',
  geschaeftsfuehrer: 'Jan Sommer',
  fax: '04642 921415',
  registergericht: 'Amtsgericht Flensburg',
  registernummer: 'HRB 11888 FL',
  ustId: 'DE308388020',
};

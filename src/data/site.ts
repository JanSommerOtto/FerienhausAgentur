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

  // Einzugsgebiet: Nordufer der Schlei (Angeln), Kappeln inkl. Ellenberg/Lüttfeld bis Lindaunis –
  // bewusst ohne Schwansen. Wird auf der Startseite und für Google (areaServed) verwendet.
  orte: [
    'Kappeln',
    'Ellenberg',
    'Lüttfeld',
    'Arnis',
    'Grödersby',
    'Rabenkirchen-Faulück',
    'Karschau',
    'Rabel',
    'Stoltebüll',
    'Oersberg',
    'Scheggerott',
    'Wagersrott',
    'Brarupholz',
    'Süderbrarup',
    'Ekenis',
    'Boren',
    'Kiesby',
    'Lindau',
    'Lindaunis',
  ],

  // Spamschutz (mCaptcha, selbst gehostet bei 2sm.de)
  // Der Sitekey ist öffentlich. Das Account-Secret gehört NICHT hierher (siehe anfrage-config.php).
  mcaptcha: {
    instanz: 'https://captcha.2sm.de',
    sitekey: '1NDKEOouU3AZ5aFBOyho1cChPCLsA9nx',
  },

  // Rechtliche Angaben (Impressum / Datenschutz)
  firma: 'Jan Otto UG (haftungsbeschränkt)',
  geschaeftsfuehrer: 'Jan Sommer',
  fax: '04642 921415',
  registergericht: 'Amtsgericht Flensburg',
  registernummer: 'HRB 11888 FL',
  ustId: 'DE308388020',
};

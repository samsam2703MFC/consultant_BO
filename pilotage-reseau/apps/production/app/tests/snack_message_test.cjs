/*
 * showSnack (public/assets/js/at-layout.js) : le message du serveur s'affiche, en succès comme en échec, avec deux ou trois
 * arguments. Sans navigateur : la fonction est lue dans le fichier et jouée sur un faux élément.
 *
 *   node tests/snack_message_test.cjs
 */
const fs = require('fs');
const path = require('path');
const src = fs.readFileSync(path.join(__dirname, '../public/assets/js/at-layout.js'), 'utf8');
const code = src.slice(src.indexOf('function showSnack('), src.indexOf('\n}', src.indexOf('function showSnack(')) + 2);
const box = { classes: new Set(), style: {}, textContent: '', setAttribute() {}, classList: { add: c => box.classes.add(c), remove: (...c) => c.forEach(x => box.classes.delete(x)) } };
let delay = 0;
const showSnack = new Function('document', 'setTimeout', 'clearTimeout', code + '; return showSnack;')({ getElementById: () => box }, (f, ms) => { delay = ms; return 1; }, () => {});
let failed = 0;
const check = (args, want, cls) => {
    showSnack(...args);
    const ok = box.textContent === want && box.classes.has(cls);
    if (!ok) failed++;
    console.log((ok ? 'ok   ' : 'FAIL ') + JSON.stringify(args) + ' → ' + box.textContent);
};
check([true, 'Faktura przekazana do KSeF.'], 'Faktura przekazana do KSeF.', 'is-ok');
check([false, 'Brak połączenia.'], 'Brak połączenia.', 'is-err');
check([true, 'Nie zapisano.', 'Cena zapisana.'], 'Cena zapisana.', 'is-ok');
check([true, 'Nie zapisano.', undefined], 'Zapisano.', 'is-ok');
check([true], 'Zapisano.', 'is-ok');
check([false], 'Nie udało się. Spróbuj ponownie.', 'is-err');
showSnack(true, 'x'.repeat(100));
if (delay !== 6000) { failed++; console.log('FAIL durée d’un message long : ' + delay); }
console.log(failed ? `${failed} FAIL` : 'snack_message_test: OK');
process.exit(failed ? 1 : 0);

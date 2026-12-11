import assert from 'node:assert/strict'
import { test } from 'node:test'
import { choosePreviewTitle, filenameFromDisposition, paperFromHtml, preparePrintHtml, previewScalesToFit, printSaveName } from './printPreviewHtml.js'

const autoPrint = '<script>window.onload = function () { window.print(); };</script>'
const pagination = '<script>window.addEventListener("load", paginate)</script><div id="invoice-content"></div>'

test('inline print is neutralized and the document scripts stay in place', () => {
  const html = preparePrintHtml(`<html><head><title>Facture</title></head><body>${pagination}${autoPrint}</body></html>`, 'https://ent.example/factures')
  assert.match(html, /window\.onload = null/)
  assert.doesNotMatch(html, /window\.print\(\)/)
  assert.match(html, /addEventListener\("load", paginate\)/)
  assert.match(html, /<base href="https:\/\/ent\.example\/factures">/)
  assert.equal(preparePrintHtml(html, 'https://ent.example/autre').match(/<base /g).length, 1)
})

test('paper size follows the document classes, then the last page rule', () => {
  assert.deepEqual(
    paperFromHtml('<body class="format-a4  is-portrait render-html">'),
    { width: 210, height: 297, orientation: 'portrait', label: 'A4 portrait' },
  )
  assert.deepEqual(
    paperFromHtml('<body class="format-a5 is-landscape">'),
    { width: 210, height: 148, orientation: 'landscape', label: 'A5 paysage' },
  )
  assert.equal(paperFromHtml('<body class="format-a4 receipt-80mm">').label, 'Ticket · 80 mm')
  assert.deepEqual(paperFromHtml('<style>@page { size: A4 portrait; margin: 0; }</style>').label, 'A4 portrait')
  assert.deepEqual(
    paperFromHtml('<style>@page { size: 210mm 297mm; } @page { size: 85.6mm 53.98mm; margin: 0; }</style>'),
    { width: 85.6, height: 53.98, orientation: 'landscape', label: '85,6 × 53,98 mm' },
  )
  assert.equal(paperFromHtml('').label, 'A4 portrait')
})

test('saved pdf name uses the document title instead of the application title', () => {
  assert.equal(printSaveName('Facture TEST-42 - Pose fibre : lot A?'), 'Facture TEST-42 - Pose fibre - lot A')
  assert.equal(printSaveName('ENT-SOFT — Entreprise Network Technologies'), 'Document')
  assert.equal(
    filenameFromDisposition('inline; filename="Facture.pdf"; filename*=utf-8\'\'Facture%20TEST-42%20-%20R%C3%A9seau.pdf'),
    'Facture TEST-42 - Réseau',
  )
})

test('paginated invoices keep their own scale and generic titles fall back', () => {
  assert.equal(previewScalesToFit('<div id="invoice-content"></div>'), false)
  assert.equal(previewScalesToFit('<section class="card-sheet"></section>'), true)
  assert.equal(choosePreviewTitle('<title>Facture — ENT</title>', 'Document'), 'Facture — ENT')
  assert.equal(choosePreviewTitle('<title>Document — ENT TECHNOLOGY</title>', 'RPT-12'), 'RPT-12')
  assert.equal(choosePreviewTitle('<title>  </title>', ''), 'Document')
})

const STOCKS = {
  a4: { short: 210, long: 297 },
  a5: { short: 148, long: 210 },
}

export function preparePrintHtml(html, baseHref = '') {
  let next = String(html || '').replace(
    /window\.onload\s*=\s*function\s*\(\)\s*\{\s*window\.print\(\)\s*;\s*\}\s*;?/g,
    'window.onload = null',
  )
  if (!baseHref || /<base\s/i.test(next)) return next
  const base = `<base href="${String(baseHref).replace(/"/g, '&quot;')}">`
  return /<head[^>]*>/i.test(next)
    ? next.replace(/<head[^>]*>/i, (head) => `${head}${base}`)
    : `<head>${base}</head>${next}`
}

export function titleFromHtml(html) {
  const raw = String(html || '').match(/<title[^>]*>([\s\S]*?)<\/title>/i)?.[1] || ''
  return raw
    .replace(/<[^>]+>/g, '')
    .replace(/&nbsp;/gi, ' ')
    .replace(/&amp;/gi, '&')
    .replace(/&lt;/gi, '<')
    .replace(/&gt;/gi, '>')
    .replace(/&quot;/gi, '"')
    .replace(/&#0*39;/gi, "'")
    .replace(/\s+/g, ' ')
    .trim()
}

export function choosePreviewTitle(html, fallback = '') {
  const extracted = titleFromHtml(html)
  const generic = !extracted || /^document(?:\s*[—–-].*)?$/i.test(extracted)
  return (!generic && extracted) || fallback || extracted || 'Document'
}

export function printSaveName(title) {
  const raw = String(title || '').trim()
  if (!raw || /^ENT-SOFT\b/i.test(raw)) return 'Document'
  const name = raw
    .replace(/[\\/:*?"<>|]+/g, ' - ')
    .replace(/\s+/g, ' ')
    .replace(/(?:\s*-\s*)+$/g, '')
    .replace(/^(?:\s*-\s*)+/g, '')
    .trim()
  return name || 'Document'
}

export function filenameFromDisposition(header) {
  const value = String(header || '')
  const encoded = value.match(/filename\*\s*=\s*(?:UTF-8''|utf-8'')([^;]+)/i)
  const plain = value.match(/filename\s*=\s*"([^"]+)"/i) || value.match(/filename\s*=\s*([^;]+)/i)
  const raw = encoded?.[1] || plain?.[1] || ''
  let name = raw.trim().replace(/^"(.*)"$/, '$1')
  if (encoded) {
    try {
      name = decodeURIComponent(name)
    } catch {
      name = raw.trim()
    }
  }
  return printSaveName(name.replace(/\.(pdf|html|xlsx|csv|docx)$/i, ''))
}

export function previewScalesToFit(html) {
  return !/\bid\s*=\s*["']invoice-content["']/i.test(String(html || ''))
}

function namedPaper(stock, orientation) {
  const dims = STOCKS[stock] || STOCKS.a4
  const landscape = orientation === 'landscape'
  return {
    width: landscape ? dims.long : dims.short,
    height: landscape ? dims.short : dims.long,
    orientation: landscape ? 'landscape' : 'portrait',
    label: `${(STOCKS[stock] ? stock : 'a4').toUpperCase()} ${landscape ? 'paysage' : 'portrait'}`,
  }
}

function formatMm(value) {
  return String(Math.round(value * 100) / 100).replace('.', ',')
}

function paperFromDimensions(width, height) {
  const known = [
    [210, 297, 'a4', 'portrait'],
    [297, 210, 'a4', 'landscape'],
    [148, 210, 'a5', 'portrait'],
    [210, 148, 'a5', 'landscape'],
  ]
  const hit = known.find(([w, h]) => Math.abs(w - width) < 1 && Math.abs(h - height) < 1)
  if (hit) return namedPaper(hit[2], hit[3])
  return {
    width,
    height,
    orientation: width > height ? 'landscape' : 'portrait',
    label: `${formatMm(width)} × ${formatMm(height)} mm`,
  }
}

function paperFromSize(size) {
  const named = String(size || '').trim().match(/^(A4|A5)\s+(portrait|landscape)$/i)
  if (named) return namedPaper(named[1].toLowerCase(), named[2].toLowerCase())
  if (/80mm/i.test(size) && /auto/i.test(size)) {
    return { width: 80, height: null, orientation: null, label: 'Ticket · 80 mm' }
  }
  const dims = [...String(size).matchAll(/([\d.]+)\s*mm/gi)].map((match) => Number(match[1]))
  if (dims.length >= 2) return paperFromDimensions(dims[0], dims[1])
  return namedPaper('a4', 'portrait')
}

export function paperFromHtml(html) {
  const source = String(html || '')
  const classes = source.match(/<body[^>]*\bclass\s*=\s*["']([^"']*)["']/i)?.[1] || ''
  if (/(?:^|\s)receipt-80mm(?:\s|$)/.test(classes)) {
    return { width: 80, height: null, orientation: null, label: 'Ticket · 80 mm' }
  }
  const stock = /(?:^|\s)format-a5(?:\s|$)/.test(classes) ? 'a5' : /(?:^|\s)format-a4(?:\s|$)/.test(classes) ? 'a4' : ''
  if (stock) {
    const orientation = /(?:^|\s)is-landscape(?:\s|$)/.test(classes) ? 'landscape' : 'portrait'
    return namedPaper(stock, orientation)
  }
  const sizes = [...source.matchAll(/@page[^{]*\{[^}]*\bsize:\s*([^;]+);/gi)]
  const size = sizes.at(-1)?.[1]
  if (size) return paperFromSize(size)
  return namedPaper('a4', 'portrait')
}

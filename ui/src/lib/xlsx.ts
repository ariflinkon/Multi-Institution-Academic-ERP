import { strFromU8, strToU8, unzipSync, zipSync } from 'fflate'

export type Cell = string | number | null | undefined
const esc = (s: string) => s.replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]!).replace(/[\u0000-\u0008\u000b\u000c\u000e-\u001f]/g, '')
const col = (i: number): string => (i >= 26 ? col(Math.floor(i / 26) - 1) : '') + String.fromCharCode(65 + i % 26)
/** Small Excel files, without a library for everything Excel can do. The first line is bold. */
export function xlsx(sheets: { name: string; rows: Cell[][] }[]): Blob {
  const f: Record<string, Uint8Array> = {}, x = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>', o = 'http://schemas.openxmlformats.org', add = (n: string, s: string) => { f[n] = strToU8(x + s) }
  add('[Content_Types].xml', `<Types xmlns="${o}/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>${sheets.map((_, i) => `<Override PartName="/xl/worksheets/sheet${i + 1}.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>`).join('')}</Types>`)
  add('_rels/.rels', `<Relationships xmlns="${o}/package/2006/relationships"><Relationship Id="r1" Type="${o}/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>`)
  add('xl/workbook.xml', `<workbook xmlns="${o}/spreadsheetml/2006/main" xmlns:r="${o}/officeDocument/2006/relationships"><sheets>${sheets.map((s, i) => `<sheet name="${esc(s.name.replace(/[\\/?*[\]:]/g, ' ').slice(0, 31))}" sheetId="${i + 1}" r:id="r${i + 1}"/>`).join('')}</sheets></workbook>`)
  add('xl/_rels/workbook.xml.rels', `<Relationships xmlns="${o}/package/2006/relationships">${sheets.map((_, i) => `<Relationship Id="r${i + 1}" Type="${o}/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet${i + 1}.xml"/>`).join('')}<Relationship Id="s1" Type="${o}/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>`)
  add('xl/styles.xml', `<styleSheet xmlns="${o}/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="2"><xf xfId="0"/><xf fontId="1" applyFont="1" xfId="0"/></cellXfs></styleSheet>`)
  sheets.forEach((s, i) => add(`xl/worksheets/sheet${i + 1}.xml`, `<worksheet xmlns="${o}/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols>${(s.rows[0] ?? ['']).map((_, c) => `<col min="${c + 1}" max="${c + 1}" width="${Math.min(40, Math.max(10, ...s.rows.slice(0, 200).map((r) => String(r[c] ?? '').length + 2)))}" customWidth="1"/>`).join('')}</cols><sheetData>${s.rows.map((r, n) => `<row r="${n + 1}">${r.map((v, c) => v === null || v === undefined || v === '' ? '' : typeof v === 'number' ? `<c r="${col(c)}${n + 1}"${n ? '' : ' s="1"'}><v>${v}</v></c>` : `<c r="${col(c)}${n + 1}" t="inlineStr"${n ? '' : ' s="1"'}><is><t xml:space="preserve">${esc(v)}</t></is></c>`).join('')}</row>`).join('')}</sheetData></worksheet>`))
  return new Blob([zipSync(f) as Uint8Array<ArrayBuffer>], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' })
}
/** The first sheet of an Excel file, or a CSV file, as rows of text. Dates come out as 2026-01-31. */
export async function readSheet(file: File): Promise<string[][]> {
  const bytes = new Uint8Array(await file.arrayBuffer())
  if (bytes[0] !== 0x50 || bytes[1] !== 0x4b) return csv(new TextDecoder().decode(bytes).replace(/^\ufeff/, ''))
  const z = unzipSync(bytes, { filter: (f) => /sharedStrings|styles|worksheets\/sheet|workbook\.xml/.test(f.name) && f.originalSize < 60e6 }), xml = (n: string) => z[n] ? new DOMParser().parseFromString(strFromU8(z[n]), 'text/xml') : null
  const words = [...(xml('xl/sharedStrings.xml')?.getElementsByTagName('si') ?? [])].map((s) => [...s.getElementsByTagName('t')].map((x) => x.textContent).join(''))
  const styles = xml('xl/styles.xml'), own = new Set([...(styles?.getElementsByTagName('numFmt') ?? [])].filter((f) => /[dy]/i.test((f.getAttribute('formatCode') ?? '').replace(/"[^"]*"|\[[^\]]*\]/g, ''))).map((f) => f.getAttribute('numFmtId')))
  const dates = [...(styles?.getElementsByTagName('cellXfs')[0]?.getElementsByTagName('xf') ?? [])].map((f) => { const id = f.getAttribute('numFmtId') ?? '0'; return (+id >= 14 && +id <= 22) || own.has(id) })
  const name = Object.keys(z).filter((n) => /worksheets\/sheet\d+\.xml$/.test(n)).sort((a, b) => parseInt(a.match(/(\d+)\.xml/)![1]) - parseInt(b.match(/(\d+)\.xml/)![1]))[0], rows: string[][] = []
  for (const r of xml(name)?.getElementsByTagName('row') ?? []) {
    const line: string[] = []
    for (const c of r.getElementsByTagName('c')) {
      const at = [...(c.getAttribute('r') ?? 'A').replace(/\d/g, '')].reduce((x, l) => x * 26 + l.charCodeAt(0) - 64, 0) - 1, type = c.getAttribute('t'), v = c.getElementsByTagName('v')[0]?.textContent ?? ''
      line[at] = type === 's' ? words[+v] ?? '' : type === 'inlineStr' ? [...c.getElementsByTagName('t')].map((x) => x.textContent).join('') : v && dates[+(c.getAttribute('s') ?? 0)] ? new Date(Math.round((+v - 25569) * 864e5)).toISOString().slice(0, 10) : v
    }
    rows.push(Array.from(line, (x) => (x ?? '').trim()))
  }
  return rows.filter((r) => r.some(Boolean))
}
function csv(text: string): string[][] {
  const rows: string[][] = [[]], cut = (text.split('\n')[0].match(/\t/g)?.length ?? 0) > 1 ? '\t' : ','
  let cell = '', inside = false
  for (let i = 0; i < text.length; i++) { const c = text[i]; if (inside) { if (c === '"') { if (text[i + 1] === '"') { cell += '"'; i++ } else inside = false } else cell += c } else if (c === '"') inside = true; else if (c === cut || c === '\n') { rows.at(-1)!.push(cell.trim()); cell = ''; if (c === '\n') rows.push([]) } else if (c !== '\r') cell += c }
  rows.at(-1)!.push(cell.trim())
  return rows.filter((r) => r.some(Boolean))
}

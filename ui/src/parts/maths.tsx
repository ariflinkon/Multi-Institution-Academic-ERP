import { useEffect, useState } from 'react'
import { maths } from '../lib/papers'

/** Text with formulas between $…$ and Arabic from right to left. */
export function Maths({ text }: { text?: string | null }) {
  const [html, set] = useState<string | null>(null)
  useEffect(() => { let on = true; if (text && /[$\u0600-\u06FF]/.test(text)) void maths([text]).then((f) => on && set(f(text))); else set(null); return () => { on = false } }, [text])
  // The words of people were made harmless by maths(); only the formulas are markup.
  return html ? <span dangerouslySetInnerHTML={{ __html: html }} /> : <span style={{ whiteSpace: 'pre-line' }}>{text}</span>
}

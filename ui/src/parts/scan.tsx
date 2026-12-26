import { useEffect, useRef, useState } from 'react'
import { t } from '../lib/words'
import { Btn } from './ui'

type Detector = { detect(s: CanvasImageSource): Promise<{ rawValue: string }[]> }
/** The camera of the phone as a reader of QR codes. The same code is not read twice within three seconds. */
export function Scanner({ found }: { found: (code: string) => void }) {
  const video = useRef<HTMLVideoElement>(null), [bad, setBad] = useState(''), cb = useRef(found), [turn, again] = useState(0)
  cb.current = found
  useEffect(() => {
    let on = true, stream: MediaStream | null = null, last = '', when = 0
    void (async () => {
      try { stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment', width: { ideal: 1280 } } }) } catch { setBad(t('ক্যামেরার অনুমতি দিন, তারপর আবার চেষ্টা করুন।')); return }
      const v = video.current
      if (!on || !v) { stream.getTracks().forEach((x) => x.stop()); return }
      v.srcObject = stream; await v.play().catch(() => {})
      const D = (window as unknown as { BarcodeDetector?: new (o: object) => Detector }).BarcodeDetector, det = D ? new D({ formats: ['qr_code'] }) : null
      const jsqr = det ? null : (await import('jsqr')).default, c = document.createElement('canvas'), g = c.getContext('2d', { willReadFrequently: true })!
      while (on) {
        await new Promise((ok) => setTimeout(ok, 160))
        if (!v.videoWidth) continue
        let code = ''
        try { if (det) code = (await det.detect(v))[0]?.rawValue ?? ''; else { const k = Math.min(1, 640 / v.videoWidth); c.width = v.videoWidth * k; c.height = v.videoHeight * k; g.drawImage(v, 0, 0, c.width, c.height); code = jsqr!(g.getImageData(0, 0, c.width, c.height).data, c.width, c.height)?.data ?? '' } } catch { /* the next picture */ }
        if (code && on && (code !== last || Date.now() - when > 3000)) { last = code; when = Date.now(); navigator.vibrate?.(60); cb.current(code) }
      }
    })()
    return () => { on = false; stream?.getTracks().forEach((x) => x.stop()) }
  }, [turn])
  return bad ? <div className="empty"><p>{bad}</p><Btn icon="camera" onClick={() => { setBad(''); again(turn + 1) }}>{t('আবার চেষ্টা করুন')}</Btn></div> : <div className="omrcam"><video ref={video} muted playsInline /><i className="hintbox" /></div>
}

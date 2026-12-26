import { useState, type ReactNode } from 'react'
import { act, uuid } from '../lib/store'
import type { FieldSpec, Row } from '../lib/types'
import { useMe } from '../lib/me'
import { t } from '../lib/words'
import { Fields, fresh, missing } from './form'
import { Btn, Sheet, useDo } from './ui'

/** The form of a register; the same for every kind, from its description. */
export function RecordForm({ kind, row, data, close, done, state, hide, title, above }: { kind: string; row?: Row; data?: Row; close: () => void; done?: (id: string) => void; state?: string; hide?: string[]; title?: string; above?: ReactNode }) {
  const { me } = useMe(), reg = me.registers[kind], fields: FieldSpec[] = reg.fields
  const [id] = useState(row?.uuid ?? uuid()), [d, set] = useState<Row>({ ...fresh(fields), ...row?.data, ...data }), [bad, setBad] = useState<string[]>([])
  const { run, busy } = useDo()
  async function save() {
    const no = missing(fields, d).filter((f) => !(kind === 'staffleave' && f === 'member')); setBad(no)
    if (no.length) return
    if (await run((x) => act('record.save', { uuid: id, kind, data: d, ...(state ? { state } : {}), ...x }), t('সেভ হয়েছে'))) { done?.(id); close() }
  }
  return <Sheet title={title ?? t(reg.name)} close={close} foot={<Btn kind="main" busy={busy} onClick={save}>{t('সেভ করুন')}</Btn>}>{above}<Fields fields={fields} value={d} set={set} owner={id} bad={bad} hide={hide} /></Sheet>
}

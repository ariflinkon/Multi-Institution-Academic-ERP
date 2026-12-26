/* Rows come from the server as they are in its tables; app/Support/Kinds.php and the migration say what is in them. */
// eslint-disable-next-line @typescript-eslint/no-explicit-any
export type Row = Record<string, any>
export type Letters = { body: string; heading: string; stack: string; heading_stack: string; faces: { family: string; weight: string; url: string; range: string }[] }
export type FieldSpec = { name: string; need: boolean; label: string; type: string; options: string[]; hint?: string }
export type Register = { name: string; module: string | null; write: boolean; fields: FieldSpec[]; states: Record<string, string> | null }
export type Brand = { name: string; name_en: string; title: string; apk: string; pictures: Record<string, string | null> & { mark: string }; colours: Record<string, string>; letters: Letters }
export type Me = {
  member: { uuid: string; name: string; role: string; phone: string | null; title: string | null; prefs: Row; by_pin: boolean; new_pin: boolean; branch: string | null }
  rights: string[]; keeper: boolean; letters: Letters; size: string; modules: string[]; possible: { id: string; name: string }[]
  institute: { uuid: string; code: string; slug: string; domain: string | null; name: string; name_en: string | null; name_ar: string | null; kinds: string[]; families: string[]; phone: string | null; address: string | null; logo: string | null; settings: Row; words: Record<string, string>; gateway: string | null; site_url: string }
  registers: Record<string, Register>; running: boolean; suspended: boolean; access: Row | null; warn_days: number; plans_url: string; prefix: string | null; receipts: number; app: boolean
  templates: Row | null; texts: Record<string, string> | null; accounts: Record<string, string>; reports: Record<string, { title: string; asks: string[]; module: string | null }> | null
  rights_all: Row | null; papers: Record<string, string> | null; rules: Row | null; open_kinds: string[]; kind_names: Record<string, [string, string]>
}
export type Door = { brand: Brand; fonts: { list: Record<string, string>; text: string[] }; support: { support_whatsapp: string | null; help_video: string | null }; push_key: string; me: Me | null }
export type Act = { uuid: string; type: string; data: Row; at: string; offline?: boolean }

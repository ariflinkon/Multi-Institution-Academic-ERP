import type { useMe } from '../lib/me'

type M = ReturnType<typeof useMe>
export type Way = { at: string; name: string; icon: string }
/** The whole menu, in the words and with the parts of this institute and the rights of this person. What is not theirs is not there. */
export function ways(m: M): { title: string; list: Way[] }[] {
  const { can, has, is, me, set } = m, solo = is('coaching') && set.solo
  const reg = (kind: string) => !!me.registers[kind]
  const on = (yes: unknown, at: string, name: string, icon: string): Way[] => yes ? [{ at, name, icon }] : []
  return [
    { title: 'প্রতিদিন', list: [
      ...on(true, '/', 'আজকের পাতা', 'today'), ...on(has('attendance') && can('attend'), '/attendance', 'হাজিরা', 'register'), ...on(has('fees') && can('fees'), '/fees', 'ফি আদায়', 'taka'),
      ...on(has('hifz') && can('hifz'), '/hifz', 'হিফজ', 'quran'), ...on(has('study') && can('teach'), '/lessons', 'পড়া ও বাড়ির কাজ', 'book'), ...on(has('kg') && can('gate', 'teach'), '/pickup', 'শিশু হস্তান্তর', 'hand'), ...on(has('kg') && can('teach'), '/care', 'শিশুর যত্ন', 'heart'),
      ...on(has('hostel') && can('hostel', 'gate'), '/hostel', 'আবাসিক ও মিল', 'meal'), ...on(has('leads') && can('leads'), '/leads', 'ভর্তির খোঁজ', 'phone'), ...on(has('closure') && can('settings'), '/closure', 'সরকারি নির্দেশে বন্ধ', 'stop'), ...on(can('approve', 'fees'), '/approvals', 'অনুমোদন ও যাচাই', 'check')] },
    { title: '{student}', list: [
      ...on(can('students', 'teach', 'fees', 'attend', 'hifz'), '/students', '{student} তালিকা', 'people'), ...on(has('admission') && can('students'), '/admission', 'ভর্তির আবেদন', 'edit'), ...on(can('settings', 'students'), '/groups', has('batches') ? 'কোর্স ও ব্যাচ' : '{group} ও {subject}', 'grid'),
      ...on(has('batches') && can('settings', 'students', 'teach', 'leads'), '/board', 'ব্যাচ বোর্ড', 'board'), ...on(can('students'), '/documents', 'সনদ, কার্ড ও পিন', 'receipt')] },
    { title: 'পড়াশোনা', list: [
      ...on(has('routine') || has('batches') && can('teach'), '/routine', 'রুটিন', 'clock'), ...on(has('exams') && can('exams', 'teach'), '/exams', 'পরীক্ষা ও ফল', 'exam'), ...on(has('questions') && can('teach'), '/questions', 'প্রশ্ন ব্যাংক', 'help'),
      ...on(has('qna') && can('teach', 'notice', 'approve'), '/qna', 'প্রশ্নোত্তর', 'message'), ...on(!solo && has('study') && can('teach'), '/study', 'সিলেবাস, ফাইল ও যত্ন', 'library'), ...on(has('extra') && can('students'), '/extra', 'অতিরিক্ত ক্লাস', 'plus'), ...on(has('noorani') && can('hifz') || has('amal') && can('hifz'), '/noorani', 'নাজেরা, নূরানী ও আমল', 'star')] },
    { title: 'টাকা', list: [
      ...on(has('accounts') && can('money'), '/money', 'হিসাব', 'fund'), ...on(has('funds') && can('donate'), '/funds', 'দান ও ফান্ড', 'hand'), ...on(has('store') && can('store', 'fees'), '/store', 'স্টক ও বিক্রি', 'box'), ...on(has('shares') && can('money', 'teach'), '/shares', can('money') ? 'শিক্ষকের পাওনা' : 'আমার পাওনা', 'person')] },
    { title: 'মানুষ ও বার্তা', list: [
      ...on(true, '/notices', 'নোটিশ', 'notice'), ...on(can('notice', 'fees', 'attend'), '/messages', 'আজকের মেসেজ', 'send'), ...on(has('talks') && can('teach', 'approve'), '/talks', 'অভিভাবকের বার্তা', 'message'), ...on(has('staff'), '/staff', can('staff') ? 'শিক্ষক ও স্টাফ' : 'আমার হাজিরা ও ছুটি', 'person'),
      ...on(has('meetings', 'surveys') && can('teach', 'notice'), '/meetings', 'সভা ও মতামত', 'people'), ...on(has('gate') && can('gate'), '/gate', 'দর্শনার্থী ও গেট', 'gate'), ...on(m.me.keeper || has('safety'), '/safety', 'গোপন অভিযোগ', 'shield')] },
    { title: 'আরও', list: [
      ...on(has('transport') && can('transport'), '/transport', 'পরিবহন', 'bus'), ...on(has('library') && can('library'), '/library', 'লাইব্রেরি', 'library'), ...on(has('clubs') && can('teach'), '/clubs', 'ক্লাব ও অনুষ্ঠান', 'club'), ...on(reg('permit'), '/records/permit', 'প্রতিষ্ঠানের কাগজ', 'paper'), ...on(has('targets'), '/records/examdate', 'পরীক্ষার ক্যালেন্ডার', 'target'), ...on(reg('holiday'), '/records/holiday', 'ছুটি ও শিক্ষাপঞ্জি', 'today'),
      ...on(me.reports && Object.keys(me.reports).length, '/reports', 'রিপোর্ট', 'chart'), ...on(has('site') && can('site'), '/website', 'ওয়েবসাইট', 'globe'), ...on(can('settings'), '/settings', 'সেটিংস', 'cog'), ...on(!can('settings'), '/settings', 'আমার সেটিংস', 'cog'), ...on(true, '/help', 'সাহায্য', 'help')] },
  ].map((g) => ({ ...g, list: g.list })).filter((g) => g.list.length)
}
/** The four doors at the bottom of the phone, with the most frequent work in the middle. */
export function bottom(m: M): { left: Way; mid: Way; right: Way } {
  const all = new Map(ways(m).flatMap((g) => g.list).map((x) => [x.at, x])), first = (...at: string[]) => at.map((a) => all.get(a)).filter(Boolean) as Way[]
  const { role } = m.me.member
  const order = role === 'accountant' ? first('/fees', '/students', '/money') : role === 'collector' ? first('/funds', '/notices', '/settings') : role === 'gate' ? first('/pickup', '/gate', '/students', '/notices') : role === 'warden' ? first('/hostel', '/attendance', '/students') : role === 'librarian' ? first('/library', '/notices', '/help') : role === 'driver' ? first('/transport', '/notices', '/help')
    : role === 'teacher' ? (m.is('madrasa') && m.has('hifz') ? first('/hifz', '/attendance', '/lessons', '/students') : first('/attendance', '/lessons', '/exams', '/students')) : m.is('coaching') ? first('/fees', '/board', '/leads', '/students', '/attendance') : first('/attendance', '/students', '/fees')
  const rest = [...order, ...first('/notices', '/staff', '/help')].filter((x, i, a) => a.indexOf(x) === i)
  return { mid: rest[0], left: rest[1], right: rest[2] }
}

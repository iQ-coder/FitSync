/*
 * The server knows foods and servings in English ("Eggs", "3 eggs", "200g").
 * These helpers show them in Arabic and turn Arabic input back into English.
 */

// English unit => [[one, two, 3-10] shown in Arabic, what people may type]
const UNITS = {
  serving: [['حصة', 'حصتان', 'حصص'], /حص(?:تان|تين|ة|ه|ص)/],
  egg: [['بيضة', 'بيضتان', 'بيضات'], /بيض(?:تان|تين|ات|ة|ه)?/],
  'rice cake': [['كعكة أرز', 'كعكتا أرز', 'كعكات أرز'], /كعك(?:تا|ات|ة|ه)? (?:ال)?[أا]رز/],
  cake: [['كعكة', 'كعكتان', 'كعكات'], /كعك(?:تان|تين|ات|ة|ه)?/],
  indomie: [['كيس إندومي', 'كيسا إندومي', 'أكياس إندومي'], /(?:كيسا? |[أا]كياس )?[إا]ندومي/],
  glass: [['كأس', 'كأسان', 'كؤوس'], /ك(?:[أا]س(?:تين|ات|ان|ين|ة|ه)?|ؤوس)/],
  tbsp: [['ملعقة كبيرة', 'ملعقتان كبيرتان', 'ملاعق كبيرة'], /(?:ملعق(?:تان|تين|ة|ه)|ملاعق)/],
  slice: [['شريحة', 'شريحتان', 'شرائح'], /شر(?:يح(?:تان|تين|ة|ه)|ائح)/],
  bottle: [['زجاجة', 'زجاجتان', 'زجاجات'], /زجاج(?:تان|تين|ات|ة|ه)|قنينة|عبوة/],
  cup: [['كوب', 'كوبان', 'أكواب'], /كوب(?:ان|ين)?|[أا]كواب/],
}

const DUAL = /(?:تان|تين|تا [أا]رز|كيسا [إا]ندومي|كوبان|كوبين|ك[أا]سان|ك[أا]سين)$/

const WEIGHT = [
  ['kg', 'كيلو ?غرام|كيلو ?جرام|كيلو|كغم|كغ'],
  ['ml', 'ميليلتر|مليلتر|ملليلتر|ميللتر|مل'],
  ['l', 'ليترات|ليتر|لترات|لتر'],
  ['g', 'غرامات|غرام|جرامات|جرام|غم|غ|جم'],
]

/** Food name in the current language. "Dates" alone already means calendar dates in the dictionary. */
export function foodName(name, t) {
  return t(name === 'Dates' ? 'Dates (fruit)' : name)
}

/** Name of a counting unit in the current language ("egg" -> "بيضة"). */
export function unitText(unit, lang) {
  return lang === 'ar' ? UNITS[unit]?.[0][0] || unit : unit
}

/** Stored serving ("3 eggs", "200g") for display. */
export function servingText(serving, lang) {
  if (!serving || lang !== 'ar') return serving || ''
  const text = serving.replace(/(\d)\s*kg\b/gi, '$1 كغ').replace(/(\d)\s*ml\b/gi, '$1 مل').replace(/(\d)\s*l\b/gi, '$1 لتر').replace(/(\d)\s*(?:grams?|gr|g)\b/gi, '$1 غ')
  const count = Number(text.match(/\d+(?:\.\d+)?/)?.[0] ?? 1)
  for (const [unit, [[one, two, few]]] of Object.entries(UNITS)) {
    const pattern = new RegExp(`(?:\\d+\\s*)?\\b${unit}(?:es|s)?\\b`, 'i')
    if (!pattern.test(text)) continue
    if (count === 2) return text.replace(pattern, two)
    return text.replace(new RegExp(`\\b${unit}(?:es|s)?\\b`, 'i'), count >= 3 && count <= 10 ? few : one)
  }
  return text
}

/** What the user typed -> the form the server reads. English input is left alone. */
export function servingToServer(typed) {
  const text = typed
    .trim()
    .replace(/[٠-٩]/g, (d) => '٠١٢٣٤٥٦٧٨٩'.indexOf(d))
    .replace(/٫/g, '.')
  if (!/[؀-ۿ]/.test(text)) return text

  for (const [unit, words] of WEIGHT) {
    const match = text.match(new RegExp(`(\\d+(?:[.,]\\d+)?)\\s*(?:${words})(?![\\u0621-\\u064a])`))
    if (match) return `${match[1]}${unit}`
  }
  for (const [unit, [, words]] of Object.entries(UNITS)) {
    const match = text.match(words)
    if (!match) continue
    const count = text.match(/\d+(?:[.,]\d+)?/)?.[0]
    // "بيضتين" means two without a number.
    const n = Number((count || (DUAL.test(match[0]) ? '2' : '1')).replace(',', '.'))
    return `${n} ${unit}${n === 1 ? '' : unit.endsWith('s') ? 'es' : 's'}`
  }
  return text
}

/** Ignore vowel marks and the letters people mix up when typing Arabic. */
const fold = (s) =>
  s
    .trim()
    .toLowerCase()
    .replace(/[ً-ْ]/g, '')
    .replace(/[أإآ]/g, 'ا')
    .replace(/ة/g, 'ه')
    .replace(/ى/g, 'ي')

/** Catalog food whose English or shown name is exactly what was typed. */
export function findFood(catalog, typed, t) {
  const q = fold(typed)
  return catalog.find((f) => fold(f.name) === q) || catalog.find((f) => fold(foodName(f.name, t)) === q)
}

export function foodMatches(food, typed, t, extra = '') {
  const q = fold(typed)
  return !q || fold(`${food.name} ${foodName(food.name, t)} ${extra}`).includes(q)
}

/** Server messages about foods contain examples, so they need their own mapping. */
export function foodError(message, t) {
  if (message.startsWith('Could not read the serving size')) return t('Could not read the serving size. Try 200g, or a number of pieces.')
  if (message.startsWith('Food not found')) return t('This food is not in the list. Pick one from above.')
  return t(message)
}

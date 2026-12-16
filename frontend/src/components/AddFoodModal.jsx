import { useState, useEffect } from 'react'
import api from '../services/api'
import { usePrefs } from '../lib/prefs'
import FoodScanner from './FoodScanner'
import { findFood, foodError, foodMatches, foodName, servingText, servingToServer, unitText } from '../lib/food'

// أول رسالة خطأ من استجابة Laravel (422)
function errorMessage(error) {
  const errors = error.response?.data?.errors
  if (errors) return Object.values(errors)[0]?.[0]
  return error.response?.data?.message || 'Something went wrong, please try again.'
}

// Other spellings people type for a brand (Arabic names, no-space variants).
const BRAND_ALIASES = {
  'Hawa Al Sham': 'هوى الشام هوا الشام hawa alsham hawa elsham',
  'New Park': 'نيو بارك نيوبارك newpark',
}

function brandText(brand) {
  return brand ? `${brand} ${BRAND_ALIASES[brand] || ''}`.toLowerCase() : ''
}

function AddFoodModal({ mealName, onClose, onAdd, initialFood = null }) {
  const { t, number, lang } = usePrefs()
  const [name, setName] = useState(initialFood ? foodName(initialFood.name, t) : '')
  const [serving, setServing] = useState(servingText(initialFood?.description, lang))

  const [catalog, setCatalog] = useState([])
  const [brand, setBrand] = useState('')
  const [preview, setPreview] = useState(null)
  const [previewError, setPreviewError] = useState('')
  const [submitError, setSubmitError] = useState('')
  const [saving, setSaving] = useState(false)

  const [scanning, setScanning] = useState(false)
  const [scanned, setScanned] = useState(null) // a food found by barcode or typed in from a label

  const isEditing = Boolean(initialFood)

  // قائمة الأطعمة من قاعدة البيانات
  useEffect(() => {
    api
      .get('/foods')
      .then((res) => setCatalog(res.data.data || []))
      .catch(() => setCatalog([]))
  }, [])

  // The typed name may be Arabic; the server looks foods up by their English name.
  const pickedFood = findFood(catalog, name, t)
  const original = initialFood && name === foodName(initialFood.name, t) ? initialFood.name : null
  const serverName = pickedFood?.name || original || name.trim()
  const serverServing = servingToServer(serving)
  const scannedId = scanned?.food_id
  const perUnit = (food) => (food.serving_unit ? `1 ${unitText(food.serving_unit, lang)}` : servingText('100g', lang))

  // الباك هو من يحسب السعرات والماكروز: نرسل الاسم والحجم فقط
  useEffect(() => {
    setPreview(null)
    setPreviewError('')

    if (!(scannedId || serverName) || !serverServing) return

    let cancelled = false

    const timer = setTimeout(async () => {
      try {
        const res = await api.post('/foods/calculate', {
          ...(scannedId ? { food_id: scannedId } : { name: serverName }),
          serving: serverServing,
        })

        if (!cancelled) setPreview(res.data)
      } catch (error) {
        if (!cancelled) setPreviewError(errorMessage(error))
      }
    }, 350)

    return () => {
      cancelled = true
      clearTimeout(timer)
    }
  }, [scannedId, serverName, serverServing])

  function pickFood(food) {
    setName(foodName(food.name, t))
    setServing((current) => current.trim() || perUnit(food))
  }

  function pickScanned(food) {
    setScanned(food)
    setScanning(false)
    setServing(perUnit(food))
  }

  async function handleSubmit(event) {
    event.preventDefault()

    if (!preview || saving) return

    setSaving(true)
    setSubmitError('')

    try {
      await onAdd({
        food_id: preview.food.food_id,
        name: preview.food.name,
        serving: serverServing,
      })

      onClose()
    } catch (error) {
      setSubmitError(errorMessage(error))
      setSaving(false)
    }
  }

  const brands = [...new Set(catalog.filter((food) => !food.barcode).map((food) => food.brand).filter(Boolean))].sort()
  const visibleFoods = catalog.filter(
    (food) =>
      (!brand || food.brand === brand) &&
      foodMatches(food, name, t, brandText(food.brand))
  )

  const nutrition = preview?.nutrition

  return (
    <div className="modal-overlay" onClick={onClose}>
      <div
        className="food-modal"
        onClick={(event) => event.stopPropagation()}
      >
        <div className="modal-header">
          <div>
            <span className="eyebrow">{t('NUTRITION TRACKER')}</span>
            <h2>{isEditing ? t('Edit Food') : t('Add Food')}</h2>
            <p>
              {isEditing ? t('Update {meal}.', { meal: t(mealName) }) : t('Add an entry to {meal}.', { meal: t(mealName) })}
            </p>
          </div>

          <button
            type="button"
            className="modal-close"
            onClick={onClose}
          >
            ×
          </button>
        </div>

        {scanning ? (
          <>
            <FoodScanner onFood={pickScanned} />
            <button type="button" className="text-button" onClick={() => setScanning(false)}>
              ← {t('Back to the food list')}
            </button>
          </>
        ) : (
        <form onSubmit={handleSubmit}>
          {scanned ? (
            <div className="scanned-food">
              <div className="grow">
                <strong dir="auto">{scanned.name}</strong>
                <small>
                  {[scanned.brand, t('{n} kcal per 100 g', { n: number(scanned.calories_per_100g) })].filter(Boolean).join(' · ')}
                </small>
              </div>
              <button type="button" className="icon-btn" onClick={() => setScanned(null)} aria-label={t('Choose another food')} title={t('Choose another food')}>
                ✕
              </button>
            </div>
          ) : (
          <>
          <button type="button" className="btn btn-ghost" onClick={() => setScanning(true)}>
            📷 {t('Scan barcode')}
          </button>
          <label>
            {t('Food name')}
            <input
              name="name"
              value={name}
              onChange={(event) => setName(event.target.value)}
              placeholder={t('e.g. Chicken Breast')}
              autoComplete="off"
              required
            />
          </label>

          {brands.length > 0 && (
            <div className="food-chips brand-filter" role="group" aria-label={t('Filter by brand')}>
              {['', ...brands].map((item) => (
                <button
                  type="button"
                  key={item || 'all'}
                  className={brand === item ? 'food-chip active' : 'food-chip'}
                  aria-pressed={brand === item}
                  onClick={() => setBrand(item)}
                >
                  <span>{item ? t(item) : t('All foods')}</span>
                  {item && <small>{t('Syrian brand')}</small>}
                </button>
              ))}
            </div>
          )}

          {visibleFoods.length > 0 && (
            <div className="food-chips">
              {visibleFoods.map((food) => (
                <button
                  type="button"
                  key={food.food_id}
                  className={
                    food === pickedFood
                      ? 'food-chip active'
                      : 'food-chip'
                  }
                  onClick={() => pickFood(food)}
                >
                  <span>
                    {food.emoji || '🍽'} {foodName(food.name, t)}
                  </span>
                  <small>
                    {t('per {unit}', { unit: perUnit(food) })}
                  </small>
                </button>
              ))}
            </div>
          )}
          </>
          )}

          <label>
            {t('Serving size')}
            <input
              name="serving"
              value={serving}
              onChange={(event) => setServing(event.target.value)}
              placeholder={t('e.g. 200g  or  3 eggs')}
              autoComplete="off"
              required
            />
          </label>

          <div className="form-divider">
            {t('NUTRITION (CALCULATED AUTOMATICALLY)')}
          </div>

          {nutrition ? (
            <div className="nutrition-preview">
              <div>
                <strong>{number(nutrition.calories)}</strong>
                <span>{t('kcal')}</span>
              </div>
              <div>
                <strong>{number(nutrition.protein_g)} {t('g')}</strong>
                <span>{t('Protein')}</span>
              </div>
              <div>
                <strong>{number(nutrition.carbs_g)} {t('g')}</strong>
                <span>{t('Carbs')}</span>
              </div>
              <div>
                <strong>{number(nutrition.fat_g)} {t('g')}</strong>
                <span>{t('Fat')}</span>
              </div>
            </div>
          ) : (
            <p className="preview-hint">
              {previewError ? foodError(previewError, t) : t('Enter a food and a serving size to see the nutrition.')}
            </p>
          )}

          {scanned ? !scanned.mine && (
            <p className="preview-hint">{t('Compare with the label: anyone can edit the food database, so it can contain mistakes.')}</p>
          ) : pickedFood?.brand && !pickedFood.barcode && (
            <p className="preview-hint">
              {t('Typical values for this kind of product. Check the {brand} package label for exact numbers.', { brand: t(pickedFood.brand) })}
            </p>
          )}

          {submitError && <p className="form-error">{foodError(submitError, t)}</p>}

          <div className="modal-actions">
            <button
              type="button"
              className="cancel-button"
              onClick={onClose}
            >
              {t('Cancel')}
            </button>

            <button
              type="submit"
              className="save-food-button"
              disabled={!preview || saving}
            >
              {isEditing ? t('Save Changes') : t('Add Food')}
            </button>
          </div>
        </form>
        )}
      </div>
    </div>
  )
}

export default AddFoodModal

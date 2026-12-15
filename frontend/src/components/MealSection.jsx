
import { useState } from 'react'
import AddFoodModal from './AddFoodModal'
import { usePrefs } from '../lib/prefs'
import { foodName, servingText } from '../lib/food'

function MealSection({ meal, onAddFood, onEditFood, onDeleteFood }) {
  const { t, number, lang } = usePrefs()
  const [expanded, setExpanded] = useState(true)
  const [showModal, setShowModal] = useState(false)
  const [editingIndex, setEditingIndex] = useState(null)

  // Calculate meal totals from its food entries
  const mealTotals = meal.foods.reduce(
    (totals, food) => ({
      calories: totals.calories + Number(food.calories || 0),
      protein: totals.protein + Number(food.protein || 0),
      carbs: totals.carbs + Number(food.carbs || 0),
      fat: totals.fat + Number(food.fat || 0),
    }),
    { calories: 0, protein: 0, carbs: 0, fat: 0 }
  )

  function openAddModal() {
    setEditingIndex(null)
    setShowModal(true)
  }

  function openEditModal(index) {
    setEditingIndex(index)
    setShowModal(true)
  }

  function closeModal() {
    setShowModal(false)
    setEditingIndex(null)
  }

  function handleSave(food) {
    return editingIndex !== null
      ? onEditFood(meal.name, editingIndex, food)
      : onAddFood(meal.name, food)
  }

  const editingFood =
    editingIndex !== null ? meal.foods[editingIndex] : null

  return (
    <>
      <section className="meal-card">
        <div
          className="meal-header"
          onClick={() => setExpanded(!expanded)}
        >
          <div className="meal-info">
            <div className="meal-icon">{meal.icon}</div>

            <div>
              <h3>{t(meal.name)}</h3>
              <span>{t(meal.time)}</span>

              <div className="meal-macros">
                <strong>{number(mealTotals.calories)} {t('kcal')}</strong>
                <span>{t('{n}g P', { n: number(mealTotals.protein, 1) })}</span>
                <span>{t('{n}g C', { n: number(mealTotals.carbs, 1) })}</span>
                <span>{t('{n}g F', { n: number(mealTotals.fat, 1) })}</span>
              </div>
            </div>
          </div>

          <div className="meal-header-right">
            <button
              type="button"
              onClick={(event) => {
                event.stopPropagation()
                openAddModal()
              }}
            >
              + {t('Add Food')}
            </button>

            <span>{expanded ? '⌃' : '⌄'}</span>
          </div>
        </div>

        {expanded && (
          <div className="meal-food-list">
            {meal.foods.map((food, index) => (
              <div className="food-row" key={`${food.name}-${index}`}>
                <div className="food-details">
                  <h4>{foodName(food.name, t)}</h4>
                  <p>{servingText(food.description, lang)}</p>
                </div>

                <div className="food-nutrition">
                  <strong>{number(food.calories)} {t('kcal')}</strong>

                  <span>
                    {t('{n}g P', { n: number(food.protein, 1) })} · {t('{n}g C', { n: number(food.carbs, 1) })} · {t('{n}g F', { n: number(food.fat, 1) })}
                  </span>

                  <div className="food-actions">
                    <button
                      type="button"
                      className="food-edit-button"
                      onClick={() => openEditModal(index)}
                    >
                      {t('Edit')}
                    </button>

                    <button
                      type="button"
                      className="food-delete-button"
                      onClick={() => onDeleteFood(meal.name, index)}
                    >
                      {t('Delete')}
                    </button>
                  </div>
                </div>
              </div>
            ))}

            {meal.foods.length === 0 && (
              <p className="empty-meal">
                {t('No food added yet. Start by adding a meal.')}
              </p>
            )}
          </div>
        )}
      </section>

      {showModal && (
        <AddFoodModal
          mealName={meal.name}
          initialFood={editingFood}
          onClose={closeModal}
          onAdd={handleSave}
        />
      )}
    </>
  )
}

export default MealSection

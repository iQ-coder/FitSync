/* Kinds and levels of classes. Keys match AvailabilitySlot::CLASS_TYPES and LEVELS in the backend. */

export const CLASS_TYPES = {
  yoga: { label: 'Yoga', icon: '🧘' },
  pilates: { label: 'Pilates', icon: '🤸' },
  hiit: { label: 'HIIT', icon: '🔥' },
  spinning: { label: 'Spinning', icon: '🚴' },
  strength: { label: 'Strength', icon: '🏋' },
  boxing: { label: 'Boxing', icon: '🥊' },
  dance: { label: 'Dance', icon: '💃' },
  stretching: { label: 'Stretching', icon: '🙆' },
  other: { label: 'Other', icon: '▤' },
}

export const LEVELS = { all: 'All levels', beginner: 'Beginner', intermediate: 'Intermediate', advanced: 'Advanced' }

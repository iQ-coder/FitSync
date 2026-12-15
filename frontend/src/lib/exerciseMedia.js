/** Number of frames in each exercise picture (public/exercises/<slug>.webp). See the LICENSE.md there for credits. */
const FRAMES = {
  'barbell-back-squat': 2,
  'goblet-squat': 2,
  'romanian-deadlift': 2,
  'walking-lunge': 2,
  'leg-press': 2,
  'standing-calf-raise': 2,
  'barbell-bench-press': 2,
  'incline-dumbbell-press': 2,
  'push-up': 2,
  'cable-fly': 2,
  'pull-up': 2,
  'lat-pulldown': 2,
  'bent-over-barbell-row': 2,
  'seated-cable-row': 2,
  'deadlift': 2,
  'overhead-press': 2,
  'dumbbell-lateral-raise': 2,
  'face-pull': 2,
  'barbell-curl': 2,
  'hammer-curl': 2,
  'triceps-rope-pushdown': 2,
  'bench-dip': 2,
  'plank': 1,
  'hanging-knee-raise': 2,
  'russian-twist': 2,
  'dead-bug': 2,
  'treadmill-run': 2,
  'stationary-bike-intervals': 2,
  'jump-rope': 2,
  'burpee': 3,
  'kettlebell-swing': 2,
  'front-squat': 2,
  'bulgarian-split-squat': 2,
  'hip-thrust': 2,
  'leg-extension': 2,
  'lying-leg-curl': 2,
  'seated-leg-curl': 2,
  'hack-squat': 2,
  'sumo-deadlift': 2,
  'dumbbell-romanian-deadlift': 2,
  'step-up': 2,
  'hip-abduction': 2,
  'hip-adduction': 2,
  'seated-calf-raise': 2,
  'bodyweight-squat': 2,
  'glute-bridge': 2,
  'wall-sit': 1,
  'dumbbell-bench-press': 2,
  'incline-barbell-bench-press': 2,
  'decline-bench-press': 2,
  'chest-press-machine': 2,
  'pec-deck': 2,
  'dumbbell-fly': 2,
  'chest-dip': 2,
  'incline-push-up': 2,
  'chin-up': 2,
  'one-arm-dumbbell-row': 2,
  't-bar-row': 2,
  'machine-row': 2,
  'straight-arm-pulldown': 2,
  'close-grip-lat-pulldown': 2,
  'back-extension': 2,
  'rack-pull': 2,
  'barbell-shrug': 2,
  'inverted-row': 2,
  'seated-dumbbell-shoulder-press': 2,
  'arnold-press': 2,
  'machine-shoulder-press': 2,
  'cable-lateral-raise': 2,
  'rear-delt-fly': 2,
  'reverse-pec-deck': 2,
  'front-raise': 2,
  'upright-row': 2,
  'pike-push-up': 2,
  'dumbbell-curl': 2,
  'ez-bar-curl': 2,
  'preacher-curl': 2,
  'incline-dumbbell-curl': 2,
  'cable-curl': 2,
  'concentration-curl': 2,
  'skull-crusher': 2,
  'overhead-triceps-extension': 2,
  'close-grip-bench-press': 2,
  'triceps-bar-pushdown': 2,
  'triceps-dip': 2,
  'crunch': 2,
  'cable-crunch': 1,
  'hanging-leg-raise': 2,
  'ab-wheel-rollout': 1,
  'side-plank': 1,
  'mountain-climber': 2,
  'leg-raise': 2,
  'bicycle-crunch': 2,
  'outdoor-run': 2,
  'walking': 2,
  'cycling': 2,
  'rowing-machine': 2,
  'elliptical': 2,
  'stair-climber': 2,
  'clean-and-press': 3,
  'thruster': 3,
  'farmer-s-walk': 2,
  'kettlebell-goblet-squat': 2,
  'battle-ropes': 2,
}

const slug = (name) =>
  String(name || '')
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-|-$/g, '')

/** { strip, thumb, frames } for an exercise name, or null when there is no picture. */
export function exercisePicture(name) {
  const key = slug(name)
  if (!Object.hasOwn(FRAMES, key)) return null
  const base = `${import.meta.env.BASE_URL}exercises/${key}`
  return { strip: `${base}.webp`, thumb: `${base}-thumb.webp`, frames: FRAMES[key] }
}

/** YouTube tutorial for each built-in exercise: video id, then the channel. */
const VIDEOS = {
  'barbell-back-squat': 'aOzrA4FgnM0', // Max Euceda
  'romanian-deadlift': '3VXmecChYYM', // Max Euceda
  'goblet-squat': 'gCESNsDsbqk', // BuiltLean®
  'walking-lunge': 'Pbmj6xPo-Hw', // Buff Dudes Workouts
  'leg-press': '4PYXEYqgCqk', // Ry the fitness guy
  'standing-calf-raise': 'SVtg-1loH4c', // Colossus Fitness
  'incline-dumbbell-press': 'IP4oeKh1Sd4', // Max Euceda
  'barbell-bench-press': 'lWFknlOTbyM', // Max Euceda
  'push-up': 'IODxDxX7oi4', // Calisthenicmovement
  'lat-pulldown': 'AOpi-p0cJkc', // SilverSneakers
  'cable-fly': 'V5mlG3N-weQ', // Himalayan Stallion Academy
  'pull-up': 'XB_7En-zf_M', // FitnessFAQs
  'bent-over-barbell-row': 'FWJR5Ve8bnQ', // Max Euceda
  'seated-cable-row': 'vwHG9Jfu4sw', // Max Euceda
  'deadlift': 'r4MzxtBKyNE', // Men's Health
  'overhead-press': 'KP1sYz2VICk', // Max Euceda
  'barbell-curl': 'LY1V6UbRHFM', // ScottHermanFitness
  'face-pull': 'wnPX6Fwe-Fg', // JPS Health & Fitness
  'dumbbell-lateral-raise': 'PzsMitRdI_8', // Max Euceda
  'hammer-curl': 'BRVDS6HVR9Q', // Buff Dudes Workouts
  'triceps-rope-pushdown': 'vB5OHsJ3EME', // ScottHermanFitness
  'bench-dip': 'c3ZGl4pAwZ4', // ScottHermanFitness
  'plank': 'kL_NJAkCQBg', // Calisthenicmovement
  'hanging-knee-raise': 'p9hhX_Sx5v0', // Signum Fitness & Nutrition
  'russian-twist': 'DJQGX2J4IVw', // Leap Fitness
  'dead-bug': 'GbSC02oU3To', // Hinge Health
  'stationary-bike-intervals': 'Rh8VswzWDow', // The Body Coach TV by Joe Wicks
  'treadmill-run': 'P8fmIvqQEf4', // Mo Farah
  'jump-rope': 'u3zgHI8QnqE', // Well+Good
  'burpee': 'G2hv_NYhM-A', // BuiltLean®
  'bulgarian-split-squat': 'SkNsa3eBwLA', // Max Euceda
  'kettlebell-swing': 'bDCeXbMJVNs', // Zack Henderson
  'hip-thrust': 'SEdqd1n0cvg', // ScottHermanFitness
  'lying-leg-curl': 'vl5nUdE9mWM', // Physique Development
  'leg-extension': 'YyvSfVjQeL0', // ScottHermanFitness
  'seated-leg-curl': 't9sTSr-JYSs', // SilverSneakers
  'hack-squat': '0tn5K9NlCfo', // Bodybuilding.com
  'sumo-deadlift': 'JbY72Him34Q', // PureGym
  'dumbbell-romanian-deadlift': 'FQKfr1YDhEk', // ScottHermanFitness
  'step-up': '7AtIjR-QqVA', // Bodybuilding.com
  'hip-abduction': 'Nw09BzZPyVs', // Kelly Matthews
  'hip-adduction': 'GmRSV_n2E_0', // ScottHermanFitness
  'bodyweight-squat': 'Ul2idJKmpAc', // FITTR
  'glute-bridge': 'PhTDzR0TpZs', // Hinge Health
  'seated-calf-raise': '6O5hh1rBtx8', // Colossus Fitness
  'wall-sit': 'JaZNYM3zAP0', // Well+Good
  'incline-barbell-bench-press': '5kyLUGVq_pk', // Colossus Fitness
  'dumbbell-bench-press': '5cy8pPT0bs0', // Kelly Matthews
  'decline-bench-press': 'LfyQBUKR8SE', // ScottHermanFitness
  'chest-press-machine': 'P8Hx90LdGH4', // Colossus Fitness
  'pec-deck': 'H4mVGHaK2f4', // Colossus Fitness
  'chest-dip': 'sM6XUdt1rm4', // ScottHermanFitness
  'incline-push-up': 'cfns5VDVVvk', // Train With Adby - Personal Training Gym
  'chin-up': 'mRy9m2Q9_1I', // KILO Strength Society Education
  'dumbbell-fly': 'eozdVDA78K0', // ScottHermanFitness
  't-bar-row': 'j3Igk5nyZE4', // ScottHermanFitness
  'one-arm-dumbbell-row': 'dFzUjzfih7k', // Max Euceda
  'machine-row': 'FU6YQawma2Q', // Colossus Fitness
  'straight-arm-pulldown': 'AjCCGN2tU3Q', // ScottHermanFitness
  'back-extension': 'ph3pddpKzzw', // LIVESTRONG
  'close-grip-lat-pulldown': '0rzMziYkK7k', // James Harrison
  'inverted-row': 'GdyhjXlxE-U', // Colossus Fitness
  'rack-pull': 'Y99s0dNWpUw', // nutritioneering
  'seated-dumbbell-shoulder-press': 'rO_iEImwHyo', // Max Euceda
  'barbell-shrug': 'zfAHfyTB_Ao', // Renaissance Periodization
  'cable-lateral-raise': 'qitQHqNZbeM', // Colossus Fitness
  'machine-shoulder-press': '3R14MnZbcpw', // Colossus Fitness
  'rear-delt-fly': 'ttvfGg9d76c', // ScottHermanFitness
  'reverse-pec-deck': '3RLqAh8-9Pg', // James Harrison
  'front-raise': '-t7fuZ0KhDA', // ScottHermanFitness
  'pike-push-up': 'RuGjXUHRYSI', // Andrew Alinda
  'upright-row': 'amCU-ziHITM', // ScottHermanFitness
  'dumbbell-curl': 'XE_pHwbst04', // Fit Father Project - Fitness For Busy Fathers
  'preacher-curl': 'AR-oARBkYxI', // Colossus Fitness
  'cable-curl': 'NFzTWp2qpiE', // Fit Father Project - Fitness For Busy Fathers
  'ez-bar-curl': '6LrOTcr595A', // KAGED
  'concentration-curl': 'Jvj2wV0vOYU', // ScottHermanFitness
  'incline-dumbbell-curl': 'HhHHBj3qTJ4', // Max Euceda
  'skull-crusher': 'S0fmDR60X-o', // Max Euceda
  'overhead-triceps-extension': '_gsUck-7M74', // Howcast
  'triceps-bar-pushdown': '2-LAMcpzODU', // ScottHermanFitness
  'triceps-dip': '85u_8mz5lBA', // One Minute Tutorial
  'wrist-curl': 'qMtmHwaCmYI', // ScottHermanFitness
  'crunch': 'NGRKFMKhF8s', // ScottHermanFitness
  'close-grip-bench-press': 'nEF0bv2FW94', // ScottHermanFitness
  'cable-crunch': 'b9FJ4hIK3pI', // nutritioneering
  'hanging-leg-raise': '_jLskVdzS4o', // The Movement Collective
  'ab-wheel-rollout': 'rqiTPdK1c_I', // Mind Pump TV
  'side-plank': 'NXr4Fw8q60o', // Howcast
  'mountain-climber': 'cnyTQDSE884', // Well+Good
  'leg-raise': 'JB2oyawG9KI', // LIVESTRONG
  'outdoor-run': 'brFHyOtTwH4', // Global Triathlon Network
  'bicycle-crunch': 'HWX93vAoLvw', // Hinge Health
  'walking': 'q3JYT_jKs7Y', // SIKANA English
  'cycling': '4ssLDk1eX9w', // Global Cycling Network
  'rowing-machine': '4zWu1yuJ0_g', // concept2usa
  'swimming': '5HLW2AI1Ink', // Speedo
  'stair-climber': 'Zn1O9LcKW9E', // KevTheTrainer
  'clean-and-press': 'r8vi2RqW5qg', // DutchGuyFitness
  'farmer-s-walk': 'NH7Xv-7NQNQ', // Buff Dudes Workouts
  'thruster': 'u3wKkZjE8QM', // CrossFit
  'kettlebell-goblet-squat': 'MWHIs0zxkCU', // National Academy of Sports Medicine (NASM)
  'battle-ropes': 'zw0OMi00X5g', // HOIST Fitness
  'elliptical': 'YWfswVvOaiI', // Sunny Health & Fitness
  'front-squat': 'wyDbagKS7Rg', // CanditoTrainingHQ
  'arnold-press': '6Z15_WdXmVw', // Buff Dudes
}

/** The trainer's own video first, then our chosen tutorial; a YouTube search only for custom exercises without a video. */
export function exerciseVideo(name, videoUrl) {
  if (/^https?:\/\//i.test(videoUrl || '')) return { url: videoUrl, search: false }
  const key = slug(name)
  if (Object.hasOwn(VIDEOS, key)) return { url: `https://www.youtube.com/watch?v=${VIDEOS[key]}`, search: false }
  return { url: `https://www.youtube.com/results?search_query=${encodeURIComponent(`how to do ${name}`)}`, search: true }
}

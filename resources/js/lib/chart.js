/**
 * Chart primitives.
 *
 * The React build drew its two charts with Recharts. Recharts has no Vue port,
 * so rather than swapping in a different charting library — which would change
 * tick placement, curve shape and spacing, and therefore the design — the two
 * algorithms that decide what those charts actually look like are reproduced
 * here:
 *
 *   niceTicks()    — a port of `recharts-scale`'s getNiceTickValues, the code
 *                    behind every axis label and the domain the chart is drawn
 *                    against. Recharts' own defaults are reproduced: tickCount
 *                    6, decimals allowed, and a [0, 'auto'] domain that widens
 *                    to fit negative data instead of clipping it.
 *
 *   monotonePath() — a port of d3-shape's curveMonotoneX, which is what
 *                    Recharts' `type="monotone"` resolves to. A generic
 *                    Catmull-Rom or plain cubic would overshoot on the same
 *                    data and visibly change the curve.
 *
 * Everything else about the two charts — colours, stroke widths, gradients,
 * font sizes, margins — is set on the components themselves, from the values
 * the Recharts props carried.
 */

/* ------------------------------------------------------------------ *
 *  Nice ticks — port of recharts-scale
 * ------------------------------------------------------------------ */

/** Number of digits before the decimal point; 0 counts as 1. */
function digitCount(value) {
  return value === 0 ? 1 : Math.floor(Math.log(Math.abs(value)) / Math.LN10) + 1;
}

/**
 * Round a rough step up to a "nice" one.
 * `correctionFactor` is bumped by the caller when the resulting tick count
 * overshoots, which is how the original converges.
 */
function formatStep(roughStep, allowDecimals, correctionFactor) {
  if (roughStep <= 0) return 0;

  const digits = digitCount(roughStep);
  const magnitude = 10 ** digits;
  const stepRatio = roughStep / magnitude;

  // 0.05 buckets for multi-digit magnitudes, 0.1 for single — as upstream.
  const stepRatioScale = digits !== 1 ? 0.05 : 0.1;
  const amended = (Math.ceil(stepRatio / stepRatioScale) + correctionFactor) * stepRatioScale;
  const step = amended * magnitude;

  return allowDecimals ? step : Math.ceil(step);
}

function calculateStep(min, max, tickCount, allowDecimals, correctionFactor = 0) {
  if (!Number.isFinite((max - min) / (tickCount - 1))) {
    return { step: 0, tickMin: 0, tickMax: 0 };
  }

  const step = formatStep((max - min) / (tickCount - 1), allowDecimals, correctionFactor);

  // A domain that straddles zero is anchored ON zero, which is what keeps the
  // profit chart's baseline exactly on a gridline.
  let middle;
  if (min <= 0 && max >= 0) {
    middle = 0;
  } else {
    middle = (min + max) / 2;
    middle -= middle % step;
  }

  let belowCount = Math.ceil((middle - min) / step);
  let upCount = Math.ceil((max - middle) / step);
  const scaleCount = belowCount + upCount + 1;

  if (scaleCount > tickCount) {
    return calculateStep(min, max, tickCount, allowDecimals, correctionFactor + 1);
  }

  if (scaleCount < tickCount) {
    upCount = max > 0 ? upCount + (tickCount - scaleCount) : upCount;
    belowCount = max > 0 ? belowCount : belowCount + (tickCount - scaleCount);
  }

  return {
    step,
    tickMin: middle - belowCount * step,
    tickMax: middle + upCount * step,
  };
}

/**
 * The tick values for a numeric axis, plus the domain they imply.
 * Returns { ticks, min, max } — min/max are the *nice* bounds, which is what
 * the chart is scaled against, not the raw data extent.
 */
export function niceTicks([dataMin, dataMax], tickCount = 6, allowDecimals = true) {
  const count = Math.max(tickCount, 2);

  // A flat series still needs an axis. Upstream widens it by 1 either side.
  if (dataMin === dataMax) {
    const v = dataMin;
    const min = v === 0 ? 0 : v - Math.abs(v) * 0.1 - 1;
    const max = v === 0 ? 1 : v + Math.abs(v) * 0.1 + 1;
    return niceTicks([min, max], count, allowDecimals);
  }

  const { step, tickMin, tickMax } = calculateStep(dataMin, dataMax, count, allowDecimals);
  if (step === 0) return { ticks: [dataMin, dataMax], min: dataMin, max: dataMax };

  const ticks = [];
  for (let i = 0; tickMin + i * step <= tickMax + step / 2; i++) {
    // Re-round each tick: accumulating a float step drifts by the sixth or
    // seventh label and prints things like 19999.999999998.
    ticks.push(Number((tickMin + i * step).toPrecision(12)));
  }

  return { ticks, min: ticks[0], max: ticks[ticks.length - 1] };
}

/**
 * The Y domain Recharts computes for `domain={[0, 'auto']}` (its default).
 * `parseSpecifiedDomain` takes Math.min(0, dataMin), so a series that dips
 * negative widens the axis rather than being clipped at the baseline.
 */
export function autoDomain(values) {
  const nums = values.filter((v) => Number.isFinite(v));
  if (!nums.length) return [0, 1];

  return [Math.min(0, ...nums), Math.max(0, ...nums)];
}

/* ------------------------------------------------------------------ *
 *  Monotone cubic — port of d3-shape's curveMonotoneX
 * ------------------------------------------------------------------ */

const sign = (x) => (x < 0 ? -1 : 1);

/**
 * The tangent at an interior point, limited so the curve can never overshoot
 * the data — the whole point of a monotone spline.
 */
function slope3(x0, y0, x1, y1, x2, y2) {
  const h0 = x1 - x0;
  const h1 = x2 - x1;
  const s0 = (y1 - y0) / (h0 || (h1 < 0 ? -0 : 0));
  const s1 = (y2 - y1) / (h1 || (h0 < 0 ? -0 : 0));
  const p = (s0 * h1 + s1 * h0) / (h0 + h1);

  return (sign(s0) + sign(s1)) * Math.min(Math.abs(s0), Math.abs(s1), 0.5 * Math.abs(p)) || 0;
}

/**
 * The one-sided tangent used at the two endpoints, derived from the tangent at
 * the *other* end of the adjoining segment. `a` is always the earlier point.
 */
function slope2(a, b, t) {
  const h = b.x - a.x;
  return h ? ((3 * (b.y - a.y)) / h - t) / 2 : t;
}

/**
 * An SVG path through `points` ([{x, y}, …], already in pixel space) using
 * monotone cubic interpolation. Returns '' for an empty series.
 */
export function monotonePath(points) {
  const p = points.filter((pt) => Number.isFinite(pt.x) && Number.isFinite(pt.y));
  const n = p.length;
  if (!n) return '';
  if (n === 1) return `M${p[0].x},${p[0].y}`;
  if (n === 2) return `M${p[0].x},${p[0].y}L${p[1].x},${p[1].y}`;

  // Tangent at each point. Interior points get the limited three-point slope;
  // the two ends borrow the tangent of their neighbour, which is what d3 does
  // in its first point() call and again in lineEnd().
  const t = new Array(n);
  for (let i = 1; i < n - 1; i++) {
    t[i] = slope3(p[i - 1].x, p[i - 1].y, p[i].x, p[i].y, p[i + 1].x, p[i + 1].y);
  }
  t[0] = slope2(p[0], p[1], t[1]);
  t[n - 1] = slope2(p[n - 2], p[n - 1], t[n - 2]);

  let d = `M${p[0].x},${p[0].y}`;
  for (let i = 1; i < n; i++) {
    const dx = (p[i].x - p[i - 1].x) / 3;
    d += `C${p[i - 1].x + dx},${p[i - 1].y + dx * t[i - 1]},${p[i].x - dx},${p[i].y - dx * t[i]},${p[i].x},${p[i].y}`;
  }

  return d;
}

/* ------------------------------------------------------------------ *
 *  Axis helpers
 * ------------------------------------------------------------------ */

/* ------------------------------------------------------------------ *
 *  Axis label measurement and placement
 * ------------------------------------------------------------------ */

/**
 * The size of a tick label, as the axis reckons it when deciding what fits.
 *
 * This deliberately measures in the font the chart CONTAINER inherits — the
 * app's 14.5px body face — and not the 11px the label is drawn at. That is not
 * an oversight: Recharts sizes its tick labels with `getStringSize`, which
 * appends a hidden <span> under the axis group and reads its offsetWidth, and
 * that span inherits the container's font rather than the `tick={{fontSize:11}}`
 * override applied to the SVG <text>. The labels it keeps are therefore spaced
 * for a larger box than the one it paints.
 *
 * Measuring at the drawn 11px instead makes both charts keep two or three extra
 * labels at the crowded end of the series, and lets the topmost Y figure sit
 * higher than it did — both visible changes to the axis, so the original
 * behaviour is what is reproduced here.
 *
 * Returns { w, h }; `h` is the full line box, which is what keeps the outermost
 * label from being sliced by the edge of the chart.
 */
const sizeCache = new Map();
let ruler = null;

export function labelSize(text, font) {
  const key = `${font} ${text}`;
  const hit = sizeCache.get(key);
  if (hit) return hit;

  if (typeof document === 'undefined') {
    return { w: String(text).length * 7, h: 16 };
  }

  if (!ruler) {
    ruler = document.createElement('span');
    ruler.setAttribute('aria-hidden', 'true');
    Object.assign(ruler.style, {
      position: 'absolute',
      top: '-9999px',
      left: '-9999px',
      whiteSpace: 'nowrap',
      visibility: 'hidden',
      padding: '0',
      margin: '0',
    });
    document.body.appendChild(ruler);
  }

  ruler.style.font = font;
  ruler.textContent = String(text);

  const size = { w: ruler.offsetWidth, h: ruler.offsetHeight };
  sizeCache.set(key, size);

  return size;
}

/**
 * Drop the memoised sizes. Called once the web fonts have loaded: anything
 * measured before that was measured in the fallback face, and the axis would
 * otherwise keep thinning its labels for a font it is no longer drawing in.
 */
export function clearLabelCache() {
  sizeCache.clear();
}

/** The shorthand font an element inherits, in a form `style.font` accepts. */
export function inheritedFont(el) {
  if (!el || typeof getComputedStyle === 'undefined') return '14.5px system-ui, sans-serif';
  const s = getComputedStyle(el);

  return `${s.fontStyle} ${s.fontWeight} ${s.fontSize}/${s.lineHeight} ${s.fontFamily}`;
}

/**
 * Which categorical X ticks to draw — a port of Recharts' `preserveEnd`, the
 * default `interval` for an XAxis.
 *
 * It walks from the LAST tick backwards, always keeping that one (nudged inward
 * if its label would hang off the plot), and keeps each earlier candidate only
 * when the whole label fits `minTickGap` clear of the one already kept. Walking
 * from the left instead — the obvious way to write this — thins the same
 * *number* of labels but lands them one index off, which is visible as the whole
 * axis appearing shifted.
 *
 * @param labels  the formatted label for each index
 * @param centreAt (index) => x of that tick's centre
 * @param bounds  { left, right } of the plot area
 * @returns indices to render, ascending, with the clamped x for each
 */
export function preserveEndTicks(labels, centreAt, bounds, minTickGap, font) {
  const n = labels.length;
  if (n <= 0) return [];

  const half = (i) => labelSize(labels[i], font).w / 2;
  const kept = [];

  // The last tick always shows; pull it in when its label would overhang.
  let x = centreAt(n - 1);
  const overhang = x + half(n - 1) - bounds.right;
  if (overhang > 0) x -= overhang;
  kept.push({ i: n - 1, x });

  let end = x - (half(n - 1) + minTickGap);

  for (let i = n - 2; i >= 0; i--) {
    const cx = centreAt(i);
    if (cx + half(i) <= end && cx - half(i) >= bounds.left) {
      kept.push({ i, x: cx });
      end = cx - (half(i) + minTickGap);
    }
  }

  return kept.reverse();
}

/**
 * Keep a tick label inside the drawing area.
 *
 * Recharts nudges the outermost label in rather than letting it clip, which is
 * what stops the top figure on a Y axis being sliced in half by the top edge of
 * the chart. `half` is half the label's line box.
 */
export function clampLabel(coord, half, min, max) {
  return Math.min(Math.max(coord, min + half), max - half);
}

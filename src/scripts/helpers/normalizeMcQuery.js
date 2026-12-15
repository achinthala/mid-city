/**
 * MC number query normalization for Algolia product search.
 *
 * Canonical (full trimmed query only): "mc" / "m c" + optional separators
 * (# : . - spaces) + optional "NO"/"NO." + digits (+ optional trailing letters).
 * Near-miss: whole-word "mc" and a digit somewhere (when canonical did not match)
 * → do not rewrite; caller may log as mc_candidate.
 */

const CANONICAL_MC = /^m\s*c[\s#.:\-]*(?:no\.?\s*)?(\d+)(?:[a-z].*)?$/i;
const NEAR_MISS_MC = /\bmc\b.*\d|\d.*\bmc\b/i;

const nearMissLogged = new Set();
const NEAR_MISS_LOG_URL = '/api/search-log';

/**
 * @param {unknown} query
 * @returns {{ query: string, rewritten: boolean, nearMiss: boolean, original: string }}
 */
export function normalizeMcQuery(query) {
  const original = query == null ? '' : String(query);
  const trimmed = original.trim();

  if (!trimmed) {
    return { query: original, rewritten: false, nearMiss: false, original };
  }

  const canonical = trimmed.match(CANONICAL_MC);
  if (canonical) {
    return {
      query: canonical[1],
      rewritten: true,
      nearMiss: false,
      original,
    };
  }

  const nearMiss = NEAR_MISS_MC.test(trimmed);
  return {
    query: original,
    rewritten: false,
    nearMiss,
    original,
  };
}

/**
 * Fire-and-forget near-miss log (deduped per page session).
 * @param {string} originalQuery
 */
export function logMcCandidate(originalQuery) {
  const q = originalQuery == null ? '' : String(originalQuery).trim();
  if (!q || nearMissLogged.has(q)) {
    return;
  }
  nearMissLogged.add(q);

  try {
    const body = JSON.stringify({ q });
    if (typeof navigator !== 'undefined' && typeof navigator.sendBeacon === 'function') {
      const blob = new Blob([body], { type: 'application/json' });
      if (navigator.sendBeacon(NEAR_MISS_LOG_URL, blob)) {
        return;
      }
    }
    if (typeof fetch === 'function') {
      fetch(NEAR_MISS_LOG_URL, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body,
        credentials: 'same-origin',
        keepalive: true,
      }).catch(() => {});
    }
  } catch (_) {
    // logging must never break search
  }
}

/**
 * Normalize for Algolia and log near-misses. Returns the query string to send.
 * @param {unknown} query
 * @returns {string}
 */
export function normalizeMcQueryForAlgolia(query) {
  const result = normalizeMcQuery(query);
  if (result.nearMiss) {
    logMcCandidate(result.original);
  }
  return result.rewritten ? result.query : (query == null ? '' : String(query));
}

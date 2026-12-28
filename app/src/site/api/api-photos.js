// @ts-check
/**
 * Foto's uit de publieke API in de vorm die de weergave kent. De API geeft een foto als
 * `{alt, caption, width, height, variants: {breedte: adres}}`; de weergave (`trip-view.js`, `block-render.js`, …) wil een
 * adres (`url`) en een alttekst. Het adres is de grootste versie; alle versies worden onthouden (`registerVariants`),
 * zodat `imageAttributes` er een `srcset` van maakt, zoals bij de foto's van de oude opslag.
 */
const { registerVariants } = require('../../media/formats');

/**
 * De foto's van een antwoord in de vorm van de weergave.
 * @typedef {{url: string, alt: string, caption: string, width: (number|null), height: (number|null), mediaId?: string}} SitePhoto
 */

/**
 * Eén foto van de API als foto voor de weergave.
 * @param {any} photo Foto uit de API (of null).
 * @param {string} [mediaId] Id in de fotobibliotheek (voor blokken).
 * @returns {SitePhoto|null} Foto, of null zonder foto of zonder versies.
 */
function sitePhoto(photo, mediaId) {
  if (!photo || typeof photo !== 'object') return null;
  const url = registerVariants(photo.variants);
  if (!url) return null;
  return {
    url,
    alt: String(photo.alt || ''),
    caption: String(photo.caption || ''),
    width: Number.isInteger(photo.width) ? photo.width : null,
    height: Number.isInteger(photo.height) ? photo.height : null,
    ...(mediaId ? { mediaId } : {}),
  };
}

/**
 * Het adres van een foto, of leeg.
 * @param {any} photo Foto uit de API (of null).
 * @returns {string} Adres van de grootste versie.
 */
function photoUrl(photo) {
  const resolved = sitePhoto(photo);
  return resolved ? resolved.url : '';
}

/**
 * Een lijst foto's uit de API als lijst `{url, alt}` voor een galerij; foto's zonder versies vallen weg.
 * @param {any} photos Lijst foto's uit de API.
 * @returns {Array<{url: string, alt: string}>} Galerij.
 */
function galleryOf(photos) {
  if (!Array.isArray(photos)) return [];
  /** @type {Array<{url: string, alt: string}>} */
  const gallery = [];
  for (const photo of photos) {
    const resolved = sitePhoto(photo);
    if (resolved) gallery.push({ url: resolved.url, alt: resolved.alt });
  }
  return gallery;
}

/**
 * Zet in de blokken van een pagina of bericht de foto-id's (`foto`, `fotos`) om in foto's voor de weergave
 * (`{mediaId, url, alt, …}`, zoals de blokken van de oude opslag). Een foto die niet (meer) beschikbaar is, valt weg;
 * naast een lijst dia's (`dias`) hoort de foto bij de dia op dezelfde plaats, dus daar blijft de plek leeg (`null`).
 * Het origineel blijft ongewijzigd.
 * @param {any} blocks Blokken uit de API.
 * @param {Record<string, any>} photos Foto's uit de API per id.
 * @returns {any[]} Blokken voor de weergave.
 */
function resolveBlocks(blocks, photos) {
  const map = photos && typeof photos === 'object' ? photos : {};
  /**
   * @param {any} value Waarde uit de data van een blok.
   * @returns {any} Dezelfde waarde met foto-id's vervangen.
   */
  const walk = (value) => {
    if (Array.isArray(value)) return value.map(walk);
    if (!value || typeof value !== 'object') return value;
    /** @type {Record<string, any>} */
    const result = {};
    for (const [key, inner] of Object.entries(value)) {
      if (key === 'foto') result[key] = typeof inner === 'string' ? sitePhoto(map[inner], inner) : null;
      else if (key === 'fotos') {
        const resolved = (Array.isArray(inner) ? inner : []).map((id) => (typeof id === 'string' ? sitePhoto(map[id], id) : null));
        result[key] = Array.isArray(value.dias) ? resolved : resolved.filter(Boolean);
      }
      else result[key] = walk(inner);
    }
    return result;
  };
  return (Array.isArray(blocks) ? blocks : []).map((block) => ({ ...block, data: walk(block.data) }));
}

module.exports = { sitePhoto, photoUrl, galleryOf, resolveBlocks };

// @ts-check
/**
 * Het startvlak van een YouTube-video in een pagina of blogbericht: de browser maakt pas verbinding met YouTube na een
 * klik, of als de bezoeker die keuze eerder heeft laten onthouden. `public/js/site.js` zet daarna de iframe neer.
 * Alleen de video in de slider van de homepage laadt meteen (keuze Daniël 28-12-2026, `docs/avg/VERWERKERS.md`).
 */
const { html } = require('./html');
const { YOUTUBE_ORIGIN } = require('./homepage');

/**
 * Het startvlak met de uitleg, de knop en de link naar YouTube.
 * @param {{videoId: string, title: string, posterUrl?: string}} video YouTube-id (gecontroleerd), titel en eventueel
 *   een eigen foto als achtergrond (adres al geschikt voor CSS, `cssImageUrl`).
 * @returns {any} HTML.
 */
function videoConsentPanel({ videoId, title, posterUrl = '' }) {
  return html`<div class="page-content__video-wrapper cms-video" data-video-consent data-video-id="${videoId}" data-video-title="${title}" data-video-origin="${YOUTUBE_ORIGIN}">
        <div class="page-content__video cms-video__frame"${posterUrl ? html` style="background-image: url('${posterUrl}')"` : ''}>
          <div class="cms-video__notice">
            <p class="cms-video__title">${title}</p>
            <p class="cms-video__text">Deze video staat op YouTube. Speel je hem af, dan maakt je browser verbinding met YouTube (youtube-nocookie.com) en kan YouTube gegevens over je bezoek verwerken.</p>
            <p class="cms-video__actions"><button class="btn" type="button" data-video-play>Video afspelen</button>
              <a class="cms-video__link" href="${`https://www.youtube.com/watch?v=${videoId}`}" rel="noopener" target="_blank">Bekijk op YouTube</a></p>
            <label class="cms-video__remember"><input type="checkbox" data-video-remember> Video's op deze site voortaan direct laden (12 maanden, intrekbaar onder elke video)</label>
          </div>
        </div>
      </div>`;
}

module.exports = { videoConsentPanel };

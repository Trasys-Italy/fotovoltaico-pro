import L from 'leaflet';
import { roofArea, validRoof } from './tps-geo-geometry.mjs';

const sources = {
  'Emilia-Romagna': {
    url: 'https://servizigis.regione.emilia-romagna.it/wms/rer2022_rgb',
    layers: 'RER2022_RGB',
    bounds: L.latLngBounds([43.709286, 10.273176], [44.984225, 12.647846]),
    attribution: '<a href="https://geoportale.regione.emilia-romagna.it/servizi/servizi-ogc/elenco-capabilities-dei-servizi-wms/cartografia-di-base/service-42">Ortofoto RER 2022 RGB, Regione Emilia-Romagna · CC BY 4.0</a>',
  },
  Lombardia: {
    url: 'https://www.cartografia.servizirl.it/arcgis5/services/BaseMap/Ortofoto2024/ImageServer/WMSServer',
    layers: '0',
    crs: L.CRS.EPSG4326,
    attribution: '<a href="https://www.geoportale.regione.lombardia.it/">Ortofoto 2024, MASAF / Geoportale Regione Lombardia · CC BY 4.0</a>',
  },
};
const polygonStyle = { color: '#fbe958', weight: 3, fillOpacity: .3, interactive: false };
const fmt = new Intl.NumberFormat('it-IT', { maximumFractionDigits: 2 });

function formatAddress(address) {
  return [
    [address.street || address.name, address.housenumber].filter(Boolean).join(' '),
    address.postcode,
    address.city || address.town || address.district || address.locality || address.county,
  ].filter(Boolean).join(', ');
}

function bindRoof(root) {
  const part = name => root.querySelector('[data-geo-' + name + ']');
  const status = text => { part('status').textContent = text; };
  const areaInput = root.closest('form').querySelector('[name="area"]');
  if (!areaInput) return;

  part('start').addEventListener('click', () => {
    part('start').hidden = true;
    part('tools').hidden = false;
    const search = part('search');
    const choices = part('choices');
    const map = L.map(part('map'), { minZoom: 12, maxZoom: 21, scrollWheelZoom: false });
    const earth = part('earth');
    let imagery;
    const draft = L.polygon([], polygonStyle).addTo(map);
    const markers = L.layerGroup().addTo(map);
    const vertexIcon = L.divIcon({ className: 'tps-geo-vertex', iconSize: [14, 14] });
    const saved = [];
    let points = [];
    let selected = false;
    let drawing = false;
    let generation = 0;
    let debounce;
    let controller;
    let queries = 0;

    function surface() {
      const gross = saved.reduce((sum, entry) => sum + entry.area, 0);
      const percentage = part('percent');
      const useful = percentage.validity.valid && percentage.valueAsNumber > 0
        ? Math.floor(gross * percentage.valueAsNumber) / 100 : 0;
      return { gross, useful };
    }

    function update() {
      const { gross, useful } = surface();
      part('map').classList.toggle('drawing', drawing);
      part('draw').disabled = !selected || drawing;
      part('center').disabled = !drawing || points.length >= 100;
      part('undo').disabled = !drawing || !points.length;
      part('confirm').disabled = !drawing || points.length < 3;
      part('clear').disabled = !drawing && !saved.length;
      part('apply').disabled = drawing || useful < .5;
      part('summary').textContent = gross
        ? `Superficie lorda: ${fmt.format(gross)} m². Superficie utile: ${fmt.format(useful)} m².`
        : '';
    }

    function resetDraft() {
      drawing = false;
      points = [];
      draft.setLatLngs(points);
      markers.clearLayers();
    }

    function clearRoofs() {
      resetDraft();
      for (const entry of saved.splice(0)) entry.overlay.remove();
    }

    function addVertex(point) {
      if (!drawing || !point || points.length >= 100) return;
      const index = points.push(point) - 1;
      const marker = L.marker(point, { icon: vertexIcon, draggable: true, title: `Vertice ${index + 1}` }).addTo(markers);
      marker.on('drag', () => {
        points[index] = marker.getLatLng();
        draft.setLatLngs(points);
      });
      draft.setLatLngs(points);
      update();
    }

    function setEarthLink(query) {
      earth.hidden = !query;
      earth.href = 'https://earth.google.com/web/search/' + encodeURIComponent(query);
    }

    function selectAddress(point, label, region) {
      ++generation;
      controller?.abort();
      choices.replaceChildren();
      search.value = label;
      clearRoofs();
      imagery?.remove();
      selected = false;
      setEarthLink(point.join(','));
      const source = Object.hasOwn(sources, region) ? sources[region] : null;
      if (!source || (source.bounds && !source.bounds.contains(point))) {
        part('map').hidden = true;
        status('Ortofoto non disponibile per questo indirizzo. Apri Google Earth e inserisci la misura nel calcolatore.');
        update();
        return;
      }

      part('map').hidden = false;
      map.invalidateSize();
      map.setView(point, 19);
      const { url, layers, crs, attribution } = source;
      imagery = L.tileLayer.wms(url, { layers, crs: crs || map.options.crs,
        format: 'image/png', transparent: true, maxZoom: 21, attribution });
      imagery.once('tileload', () => {
        selected = true;
        status('Se il tetto è visibile, traccia il perimetro. Nelle zone senza immagini puoi aprire Google Earth.');
        update();
      });
      imagery.once('tileerror', () => {
        if (!selected) status('Ortofoto non disponibile o incompleta. Puoi aprire Google Earth.');
      });
      imagery.addTo(map);
      status('Caricamento dell’ortofoto…');
      update();
    }

    async function lookup(query, request) {
      if (queries >= 25) {
        status('Limite della ricerca di prova raggiunto. Puoi inserire la superficie manualmente.');
        return;
      }
      queries += 1;
      controller = new AbortController();
      const timeout = setTimeout(() => controller?.abort('timeout'), 8000);
      try {
        const params = new URLSearchParams({ q: query, limit: '5', countrycode: 'IT' });
        const response = await fetch('https://photon.komoot.io/api/?' + params, { signal: controller.signal, credentials: 'omit' });
        if (!response.ok) throw new Error('Geocoder unavailable');
        const { features } = await response.json();
        if (request !== generation) return;
        for (const { geometry, properties } of features) {
          const [lng, lat] = geometry.coordinates;
          const label = formatAddress(properties);
          if (!label || !Number.isFinite(lat) || !Number.isFinite(lng) || properties.countrycode !== 'IT') continue;
          const option = document.createElement('button');
          option.type = 'button';
          option.textContent = label;
          option.addEventListener('click', () => selectAddress([lat, lng], label, properties.state));
          choices.append(option);
        }
        status(choices.childElementCount ? 'Seleziona un indirizzo dai risultati.' : 'Nessun indirizzo trovato. Puoi cercarlo in Google Earth.');
      } catch {
        if (request === generation) status('Ricerca indirizzo temporaneamente non disponibile.');
      } finally {
        clearTimeout(timeout);
      }
    }

    search.addEventListener('input', () => {
      clearTimeout(debounce);
      controller?.abort();
      choices.replaceChildren();
      const request = ++generation;
      const query = search.value.trim();
      setEarthLink(query.length >= 5 ? query + ', Italia' : '');
      if (query.length >= 5) debounce = setTimeout(() => lookup(query, request), 600);
      else status('Digita almeno cinque caratteri, includendo il Comune.');
    });

    map.on('click', event => addVertex(event.latlng));
    part('center').addEventListener('click', () => addVertex(map.getCenter()));
    part('draw').addEventListener('click', () => {
      drawing = true;
      status('Aggiungi i vertici del tetto visibile.');
      update();
    });
    part('undo').addEventListener('click', () => {
      if (!points.length) return;
      points.pop();
      markers.removeLayer(markers.getLayers().at(-1));
      draft.setLatLngs(points);
      update();
    });
    part('clear').addEventListener('click', () => {
      clearRoofs();
      status('Disegno cancellato.');
      update();
    });
    part('confirm').addEventListener('click', () => {
      const area = roofArea(points);
      if (!Number.isFinite(area) || area < .5 || !validRoof(points, saved.map(entry => entry.points))) {
        status('Perimetro non valido. Correggi vertici incrociati, duplicati o sovrapposizioni.');
        return;
      }
      saved.push({ points, area, overlay: L.polygon(points, polygonStyle).addTo(map) });
      resetDraft();
      status('Perimetro confermato. Puoi aggiungere un’altra copertura o usare la superficie utile.');
      update();
    });
    part('percent').addEventListener('input', update);
    part('apply').addEventListener('click', () => {
      areaInput.value = String(surface().useful);
      areaInput.dispatchEvent(new Event('input', { bubbles: true }));
      areaInput.dispatchEvent(new Event('change', { bubbles: true }));
      status('Superficie utile inserita nel configuratore.');
      areaInput.focus();
    });
    status('Cerca un indirizzo in Italia.');
    search.focus();
  }, { once: true });
}

document.querySelectorAll('[data-tps-geo]').forEach(bindRoof);

<?php
include 'functions.php';
$page = 'map';
include 'header.php';
?>
<section class="card map-panel">
  <h2>Last heard stations map</h2>
  <div id="map"></div>
</section>

<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
  integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin=""/>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"
  integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>

<script>
const markers = {};

const smallIcon = L.icon({
  iconUrl: 'https://unpkg.com/leaflet@1.9.4/dist/images/marker-icon.png',
  shadowUrl: 'https://unpkg.com/leaflet@1.9.4/dist/images/marker-shadow.png',
  iconSize: [16, 26],
  iconAnchor: [8, 26],
  popupAnchor: [0, -26],
  shadowSize: [26, 26]
});

// Any zoom, not just whole steps: zoomed out, the world just fills the map,
// never smaller, which would show it more than once side by side or grey
// beyond the poles. The view can't go past the poles either.
var map = L.map('map', {
  zoomSnap: 0, zoomDelta: 1, worldCopyJump: true,
  maxBounds: [[-85.05, -720], [85.05, 720]], maxBoundsViscosity: 1
});
const worldZoom = () => Math.log2(Math.max(map.getSize().x, map.getSize().y) / 256);
map.setMinZoom(worldZoom());
map.setView([30, 10], worldZoom());
// The limit above holds when panning; the first view and a resize are
// pulled inside it here, so nothing beyond the poles shows
const keepInside = () => map.panInsideBounds(map.options.maxBounds, { animate: false });
keepInside();
// A resized window: keep the world filling the map
map.on('resize', () => {
  const z = worldZoom();
  map.setMinZoom(z);
  if (map.getZoom() < z) map.setZoom(z, { animate: false });
  keepInside();
});
L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
  maxZoom: 18,
  attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a> contributors, borders: <a href="https://www.naturalearthdata.com/" target="_blank" rel="noopener">Natural Earth</a>'
}).addTo(map);

// Country borders, thin, while zoomed out: the OpenStreetMap tiles draw none
// at the world view, where the map starts, and their own from zoom 5. The
// lines are Natural Earth's 1:110m land borders (public domain), in
// borders.geojson.
const bordersMaxZoom = 4;
const borders = L.geoJSON(null, {
  interactive: false,
  style: { color: '#7a7f88', weight: 0.8, opacity: 0.9 }
});
fetch('borders.geojson').then(r => r.json()).then(d => {
  borders.addData(d);
  showBorders();
}).catch(() => {});
function showBorders() {
  if (map.getZoom() <= bordersMaxZoom) borders.addTo(map);
  else borders.remove();
}
map.on('zoomend', showBorders);

const markersLayer = L.layerGroup().addTo(map);

function updateMap() {
  fetch('get_coordinates.php')
    .then(r => r.json())
    .then(data => {
      if (!Array.isArray(data)) return;
      const seen = new Set();

      data.forEach(p => {
        const lat = Number(p.lat);
        const lon = Number(p.lon);
        if (!Number.isFinite(lat) || !Number.isFinite(lon)) return;

        const key = p.callsign || `${lat},${lon}`;
        seen.add(key);

        // p.location is built and escaped by get_coordinates.php
        if (markers[key]) {
          markers[key].setLatLng([lat, lon]);
          markers[key].setPopupContent(p.location || '');
        } else {
          markers[key] = L.marker([lat, lon], { icon: smallIcon })
            .addTo(markersLayer)
            .bindPopup(p.location || '');
        }
      });

      // Remove stations whose last position is older than the marker TTL
      Object.keys(markers).forEach(key => {
        if (!seen.has(key)) {
          markersLayer.removeLayer(markers[key]);
          delete markers[key];
        }
      });
    })
    .catch(() => {});
}

updateMap();
setInterval(updateMap, 2000); // pull every 2 seconds
</script>

<?php include 'footer.php'; ?>

<?php
include 'functions.php';
$page = 'map';
include 'header.php';
?>
<div class="cards">
  <section class="card" style="width:100%;height:600px;position:relative;">
    <h2>Last heard stations map</h2>
    <div id="map" style="height:540px;border-radius:12px;"></div>
  </section>
</div>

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

var map = L.map('map').setView([20,0], 2);
// The Humanitarian style: unlike the standard OpenStreetMap tiles it draws
// country borders even zoomed out to the whole world, where the map starts.
// Same OpenStreetMap data, no API key; hosted by OpenStreetMap France.
L.tileLayer('https://{s}.tile.openstreetmap.fr/hot/{z}/{x}/{y}.png', {
  subdomains: 'abc',
  maxZoom: 19,
  attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a> contributors, tiles: <a href="https://www.hotosm.org/" target="_blank" rel="noopener">Humanitarian OSM Team</a>, hosted by <a href="https://openstreetmap.fr/" target="_blank" rel="noopener">OSM France</a>'
}).addTo(map);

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

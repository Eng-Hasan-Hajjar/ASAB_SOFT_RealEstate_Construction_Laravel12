import * as THREE from '../three/three.module.min.js';

(() => {
  'use strict';
  const canvas = document.getElementById('smart-city');
  if (!canvas) return;
  const fallback = canvas.parentElement?.querySelector('.hp-city-fallback');
  const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  const fail = () => {
    canvas.style.display = 'none';
    if (fallback) fallback.style.display = 'grid';
  };

  const probe = document.createElement('canvas');
  const probeContext = probe.getContext('webgl2') || probe.getContext('webgl');
  if (!probeContext) {
    fail();
    window.__SMART_CITY_READY__ = false;
    return;
  }

  let renderer;
  try {
    renderer = new THREE.WebGLRenderer({ canvas, alpha: true, antialias: true, powerPreference: 'high-performance' });
  } catch (error) {
    fail();
    return;
  }

  const mulberry32 = (seed) => () => {
    seed |= 0; seed = seed + 0x6D2B79F5 | 0;
    let t = Math.imul(seed ^ seed >>> 15, 1 | seed);
    t = t + Math.imul(t ^ t >>> 7, 61 | t) ^ t;
    return ((t ^ t >>> 14) >>> 0) / 4294967296;
  };
  const rand = mulberry32(0xA5AB2027);

  const scene = new THREE.Scene();
  scene.fog = new THREE.Fog(0x071827, 58, 150);
  const camera = new THREE.PerspectiveCamera(38, 1, 0.1, 240);
  const target = new THREE.Vector3(0, 8, 0);
  camera.position.set(34, 24, 42);
  camera.lookAt(target);
  camera.far = Math.max(camera.far, camera.position.length() * 5);
  camera.updateProjectionMatrix();

  renderer.setClearColor(0x000000, 0);
  renderer.outputColorSpace = THREE.SRGBColorSpace;
  renderer.toneMapping = THREE.ACESFilmicToneMapping;
  renderer.toneMappingExposure = 1.05;
  renderer.shadowMap.enabled = true;
  renderer.shadowMap.type = THREE.PCFSoftShadowMap;

  const city = new THREE.Group();
  scene.add(city);

  const hemi = new THREE.HemisphereLight(0xbfeee2, 0x071827, 1.8);
  scene.add(hemi);
  const key = new THREE.DirectionalLight(0xd9fff5, 2.6);
  key.position.set(-18, 34, 20);
  key.castShadow = true;
  key.shadow.mapSize.set(1024, 1024);
  key.shadow.camera.left = -44; key.shadow.camera.right = 44; key.shadow.camera.top = 44; key.shadow.camera.bottom = -44;
  scene.add(key);
  const rim = new THREE.PointLight(0x50dcc0, 34, 90, 1.8);
  rim.position.set(0, 16, 0);
  scene.add(rim);

  const groundMat = new THREE.MeshStandardMaterial({ color: 0x0b2638, roughness: 0.92, metalness: 0.05 });
  const ground = new THREE.Mesh(new THREE.CylinderGeometry(48, 52, 2.4, 96), groundMat);
  ground.position.y = -1.2;
  ground.receiveShadow = true;
  city.add(ground);

  const roadMat = new THREE.MeshStandardMaterial({ color: 0x12394b, roughness: 0.78, metalness: 0.08, emissive: 0x06242b, emissiveIntensity: 0.25 });
  const roadGeo = new THREE.BoxGeometry(1, 0.12, 1);
  const addRoad = (x, z, sx, sz) => {
    const road = new THREE.Mesh(roadGeo, roadMat);
    road.position.set(x, 0.04, z);
    road.scale.set(sx, 1, sz);
    road.receiveShadow = true;
    city.add(road);
  };
  for (let i = -3; i <= 3; i += 1) {
    addRoad(i * 10, 0, 1.25, 86);
    addRoad(0, i * 10, 86, 1.25);
  }

  const palette = [0x1b6b78, 0x14546a, 0x1f8790, 0x0f3d55, 0x2aa79b];
  const buildingGeo = new THREE.BoxGeometry(1, 1, 1);
  buildingGeo.translate(0, 0.5, 0);
  const buildingMat = new THREE.MeshStandardMaterial({ color: 0xffffff, roughness: 0.58, metalness: 0.28, vertexColors: true, emissive: 0x071c22, emissiveIntensity: 0.22 });
  const maxBuildings = 150;
  const buildings = new THREE.InstancedMesh(buildingGeo, buildingMat, maxBuildings);
  buildings.castShadow = true;
  buildings.receiveShadow = true;
  const dummy = new THREE.Object3D();
  const color = new THREE.Color();
  const heights = [];
  let used = 0;
  for (let gx = -4; gx <= 4; gx += 1) {
    for (let gz = -4; gz <= 4; gz += 1) {
      if (Math.abs(gx) < 1 && Math.abs(gz) < 1) continue;
      if (rand() < 0.18) continue;
      const distance = Math.hypot(gx, gz);
      const h = Math.max(2.2, (10.5 - distance * 1.15) + rand() * 8.5);
      const w = 2.3 + rand() * 2.2;
      const d = 2.3 + rand() * 2.2;
      dummy.position.set(gx * 8.6 + (rand() - 0.5) * 2.1, 0, gz * 8.6 + (rand() - 0.5) * 2.1);
      dummy.scale.set(w, h, d);
      dummy.rotation.y = (rand() - 0.5) * 0.16;
      dummy.updateMatrix();
      buildings.setMatrixAt(used, dummy.matrix);
      color.setHex(palette[Math.floor(rand() * palette.length)]).lerp(new THREE.Color(0x50dcc0), rand() * 0.22);
      buildings.setColorAt(used, color);
      heights.push(h);
      used += 1;
    }
  }
  buildings.count = used;
  buildings.instanceMatrix.needsUpdate = true;
  if (buildings.instanceColor) buildings.instanceColor.needsUpdate = true;
  city.add(buildings);

  const hubMat = new THREE.MeshStandardMaterial({ color: 0x50dcc0, emissive: 0x1fbda6, emissiveIntensity: 1.1, roughness: 0.25, metalness: 0.45 });
  const hub = new THREE.Mesh(new THREE.TorusGeometry(7.4, 0.24, 18, 96), hubMat);
  hub.rotation.x = Math.PI / 2;
  hub.position.y = 6.2;
  city.add(hub);
  const core = new THREE.Mesh(new THREE.CylinderGeometry(2.3, 3.1, 13, 48), new THREE.MeshStandardMaterial({ color: 0x12394b, emissive: 0x0a5f58, emissiveIntensity: 0.6, roughness: 0.35, metalness: 0.4 }));
  core.position.y = 6.5;
  core.castShadow = true;
  city.add(core);

  const linePositions = [];
  const pointPositions = [];
  for (let i = 0; i < used; i += 4) {
    buildings.getMatrixAt(i, dummy.matrix);
    dummy.matrix.decompose(dummy.position, dummy.quaternion, dummy.scale);
    const top = dummy.position.clone(); top.y = dummy.scale.y + 0.4;
    linePositions.push(top.x, top.y, top.z, 0, 12.8, 0);
    pointPositions.push(top.x, top.y, top.z);
  }
  const lineGeo = new THREE.BufferGeometry();
  lineGeo.setAttribute('position', new THREE.Float32BufferAttribute(linePositions, 3));
  const lines = new THREE.LineSegments(lineGeo, new THREE.LineBasicMaterial({ color: 0x50dcc0, transparent: true, opacity: 0.30 }));
  city.add(lines);
  const pointGeo = new THREE.BufferGeometry();
  pointGeo.setAttribute('position', new THREE.Float32BufferAttribute(pointPositions, 3));
  const points = new THREE.Points(pointGeo, new THREE.PointsMaterial({ color: 0xbfffee, size: 0.55, sizeAttenuation: true, transparent: true, opacity: 0.9 }));
  city.add(points);

  const beaconGeo = new THREE.SphereGeometry(0.28, 12, 12);
  const beaconMat = new THREE.MeshBasicMaterial({ color: 0x8ef0d8 });
  const beacons = new THREE.InstancedMesh(beaconGeo, beaconMat, 36);
  const beaconSeeds = [];
  for (let i = 0; i < 36; i += 1) {
    const angle = (i / 36) * Math.PI * 2;
    const radius = 15 + rand() * 20;
    beaconSeeds.push({ angle, radius, y: 3 + rand() * 12, speed: 0.12 + rand() * 0.2 });
  }
  city.add(beacons);

  let width = 1;
  let height = 1;
  let visible = true;
  let mx = 0;
  let my = 0;
  let scrollProgress = 0;
  const clock = new THREE.Clock();

  const resize = () => {
    const rect = canvas.parentElement.getBoundingClientRect();
    width = Math.max(1, Math.floor(rect.width));
    height = Math.max(1, Math.floor(rect.height));
    const dpr = Math.min(window.devicePixelRatio || 1, width < 760 ? 1.5 : 2);
    renderer.setPixelRatio(dpr);
    renderer.setSize(width, height, false);
    camera.aspect = width / height;
    camera.updateProjectionMatrix();
  };

  const render = (t) => {
    const pulse = reduced ? 0 : t;
    city.rotation.y = -0.22 + scrollProgress * 0.72 + mx * 0.16 + pulse * 0.018;
    city.rotation.x = my * 0.035;
    hub.rotation.z = pulse * 0.24;
    rim.intensity = 30 + Math.sin(pulse * 1.7) * 5;
    points.material.opacity = 0.68 + Math.sin(pulse * 2.2) * 0.22;
    beaconSeeds.forEach((seed, i) => {
      const a = seed.angle + pulse * seed.speed;
      dummy.position.set(Math.cos(a) * seed.radius, seed.y + Math.sin(pulse * 1.4 + i) * 0.5, Math.sin(a) * seed.radius);
      const s = 0.75 + Math.sin(pulse * 2.4 + i) * 0.22;
      dummy.scale.setScalar(s);
      dummy.rotation.set(0, 0, 0);
      dummy.updateMatrix();
      beacons.setMatrixAt(i, dummy.matrix);
    });
    beacons.instanceMatrix.needsUpdate = true;
    renderer.render(scene, camera);
  };

  const loop = () => {
    const t = clock.getElapsedTime();
    render(t);
    if (fallback) fallback.style.display = 'none';
    window.__SMART_CITY_READY__ = true;
    if (!reduced && visible && !document.hidden) requestAnimationFrame(loop);
  };

  const onPointer = (event) => {
    const rect = canvas.getBoundingClientRect();
    const x = ((event.clientX - rect.left) / Math.max(1, rect.width)) * 2 - 1;
    const y = ((event.clientY - rect.top) / Math.max(1, rect.height)) * 2 - 1;
    mx = THREE.MathUtils.clamp(x, -1, 1);
    my = THREE.MathUtils.clamp(y, -1, 1);
  };
  const onScroll = () => {
    const hero = document.getElementById('hero');
    if (!hero) return;
    const rect = hero.getBoundingClientRect();
    scrollProgress = THREE.MathUtils.clamp((0 - rect.top) / Math.max(1, rect.height), 0, 1);
  };

  resize();
  window.addEventListener('resize', resize, { passive: true });
  window.addEventListener('scroll', onScroll, { passive: true });
  canvas.parentElement.addEventListener('pointermove', onPointer, { passive: true });
  canvas.parentElement.addEventListener('touchmove', (event) => { if (event.touches[0]) onPointer(event.touches[0]); }, { passive: true });
  document.addEventListener('visibilitychange', () => { if (!document.hidden && !reduced) { clock.start(); loop(); } });
  if ('IntersectionObserver' in window) {
    new IntersectionObserver((entries) => {
      visible = entries[0]?.isIntersecting ?? true;
      if (visible && !reduced) loop();
    }, { threshold: 0.08 }).observe(canvas);
  }
  canvas.addEventListener('webglcontextlost', (event) => { event.preventDefault(); fail(); }, false);
  loop();
  if (reduced) render(0);
})();

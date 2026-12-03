import * as THREE from '../three/three.module.min.js';

(() => {
  'use strict';

  const canvas = document.getElementById('smart-city');
  if (!canvas) return;
  const container = canvas.parentElement;
  const fallback = container?.querySelector('.hp-city-fallback');
  const motionQuery = window.matchMedia('(prefers-reduced-motion: reduce)');
  const reduced = motionQuery.matches;
  let contextLost = false;

  window.__SMART_CITY_READY__ = false;
  window.__SMART_CITY_STATE__ = 'loading';

  const fail = () => {
    canvas.style.display = 'none';
    if (fallback) fallback.style.display = 'grid';
    window.__SMART_CITY_READY__ = false;
    window.__SMART_CITY_STATE__ = 'fallback';
  };

  const probe = document.createElement('canvas');
  const probeContext = probe.getContext('webgl2') || probe.getContext('webgl');
  if (!probeContext) {
    fail();
    return;
  }

  let renderer;
  try {
    renderer = new THREE.WebGLRenderer({
      canvas,
      alpha: true,
      antialias: true,
      powerPreference: 'high-performance'
    });
  } catch (error) {
    fail();
    return;
  }

  const mulberry32 = (seed) => () => {
    seed |= 0;
    seed = seed + 0x6D2B79F5 | 0;
    let value = Math.imul(seed ^ seed >>> 15, 1 | seed);
    value = value + Math.imul(value ^ value >>> 7, 61 | value) ^ value;
    return ((value ^ value >>> 14) >>> 0) / 4294967296;
  };
  const rand = mulberry32(0xA5AB2027);

  const scene = new THREE.Scene();
  scene.fog = new THREE.Fog(0x071827, 68, 165);
  const camera = new THREE.PerspectiveCamera(40, 1, 0.1, 240);
  const target = new THREE.Vector3(0, 7, 0);
  camera.position.set(38, 27, 46);
  camera.lookAt(target);

  renderer.setClearColor(0x000000, 0);
  renderer.outputColorSpace = THREE.SRGBColorSpace;
  renderer.toneMapping = THREE.ACESFilmicToneMapping;
  renderer.toneMappingExposure = 1.14;
  renderer.shadowMap.type = THREE.PCFSoftShadowMap;

  const city = new THREE.Group();
  scene.add(city);

  const hemisphere = new THREE.HemisphereLight(0xd8fff5, 0x0a1b28, 2.15);
  scene.add(hemisphere);
  const key = new THREE.DirectionalLight(0xe8fff9, 3.15);
  key.position.set(-20, 36, 24);
  key.castShadow = true;
  key.shadow.mapSize.set(1024, 1024);
  key.shadow.camera.left = -44;
  key.shadow.camera.right = 44;
  key.shadow.camera.top = 44;
  key.shadow.camera.bottom = -44;
  key.shadow.bias = -0.00025;
  scene.add(key);
  const fill = new THREE.DirectionalLight(0x76c8e8, 1.05);
  fill.position.set(24, 14, -20);
  scene.add(fill);
  const rim = new THREE.PointLight(0x50dcc0, 26, 85, 1.8);
  rim.position.set(0, 16, 0);
  scene.add(rim);

  const ground = new THREE.Mesh(
    new THREE.CylinderGeometry(48, 52, 2.4, 80),
    new THREE.MeshStandardMaterial({ color: 0x123244, roughness: 0.9, metalness: 0.06 })
  );
  ground.position.y = -1.2;
  ground.receiveShadow = true;
  city.add(ground);

  const roadMaterial = new THREE.MeshStandardMaterial({
    color: 0x1b4657,
    roughness: 0.78,
    metalness: 0.08,
    emissive: 0x082b32,
    emissiveIntensity: 0.28
  });
  const roadGeometry = new THREE.BoxGeometry(1, 0.12, 1);
  const addRoad = (x, z, scaleX, scaleZ) => {
    const road = new THREE.Mesh(roadGeometry, roadMaterial);
    road.position.set(x, 0.04, z);
    road.scale.set(scaleX, 1, scaleZ);
    road.receiveShadow = true;
    city.add(road);
  };
  for (let index = -3; index <= 3; index += 1) {
    addRoad(index * 10, 0, 1.25, 86);
    addRoad(0, index * 10, 86, 1.25);
  }

  const palette = [0x287f8c, 0x1e657b, 0x2b99a0, 0x194b64, 0x36b3a4];
  const buildingGeometry = new THREE.BoxGeometry(1, 1, 1);
  buildingGeometry.translate(0, 0.5, 0);
  const buildingMaterial = new THREE.MeshStandardMaterial({
    color: 0xffffff,
    roughness: 0.5,
    metalness: 0.25,
    vertexColors: true,
    emissive: 0x0a2830,
    emissiveIntensity: 0.28
  });
  const maxBuildings = 150;
  const buildings = new THREE.InstancedMesh(buildingGeometry, buildingMaterial, maxBuildings);
  buildings.castShadow = true;
  buildings.receiveShadow = true;

  const roofMaterial = new THREE.MeshStandardMaterial({
    color: 0x77d9c8,
    emissive: 0x176b62,
    emissiveIntensity: 0.55,
    roughness: 0.42,
    metalness: 0.32
  });
  const roofs = new THREE.InstancedMesh(new THREE.BoxGeometry(1, 0.12, 1), roofMaterial, maxBuildings);

  const dummy = new THREE.Object3D();
  const color = new THREE.Color();
  let used = 0;
  for (let gridX = -4; gridX <= 4; gridX += 1) {
    for (let gridZ = -4; gridZ <= 4; gridZ += 1) {
      if (Math.abs(gridX) < 1 && Math.abs(gridZ) < 1) continue;
      if (rand() < 0.18) continue;
      const distance = Math.hypot(gridX, gridZ);
      const height = Math.max(2.2, (10.5 - distance * 1.15) + rand() * 8.5);
      const width = 2.3 + rand() * 2.2;
      const depth = 2.3 + rand() * 2.2;
      const positionX = gridX * 8.6 + (rand() - 0.5) * 2.1;
      const positionZ = gridZ * 8.6 + (rand() - 0.5) * 2.1;
      const rotation = (rand() - 0.5) * 0.16;

      dummy.position.set(positionX, 0, positionZ);
      dummy.scale.set(width, height, depth);
      dummy.rotation.set(0, rotation, 0);
      dummy.updateMatrix();
      buildings.setMatrixAt(used, dummy.matrix);
      color.setHex(palette[Math.floor(rand() * palette.length)]).lerp(new THREE.Color(0x50dcc0), rand() * 0.18);
      buildings.setColorAt(used, color);

      dummy.position.set(positionX, height + 0.07, positionZ);
      dummy.scale.set(width * 0.84, 1, depth * 0.84);
      dummy.updateMatrix();
      roofs.setMatrixAt(used, dummy.matrix);
      used += 1;
    }
  }
  buildings.count = used;
  roofs.count = used;
  buildings.instanceMatrix.needsUpdate = true;
  roofs.instanceMatrix.needsUpdate = true;
  if (buildings.instanceColor) buildings.instanceColor.needsUpdate = true;
  city.add(buildings, roofs);

  const hubMaterial = new THREE.MeshStandardMaterial({
    color: 0x65e5cd,
    emissive: 0x1fbda6,
    emissiveIntensity: 1.05,
    roughness: 0.28,
    metalness: 0.42
  });
  const hub = new THREE.Mesh(new THREE.TorusGeometry(7.4, 0.22, 14, 80), hubMaterial);
  hub.rotation.x = Math.PI / 2;
  hub.position.y = 6.2;
  city.add(hub);

  const core = new THREE.Mesh(
    new THREE.CylinderGeometry(2.3, 3.1, 13, 36),
    new THREE.MeshStandardMaterial({
      color: 0x1b5062,
      emissive: 0x0a5f58,
      emissiveIntensity: 0.58,
      roughness: 0.34,
      metalness: 0.38
    })
  );
  core.position.y = 6.5;
  core.castShadow = true;
  city.add(core);

  const linePositions = [];
  const pointPositions = [];
  for (let index = 0; index < used; index += 4) {
    buildings.getMatrixAt(index, dummy.matrix);
    dummy.matrix.decompose(dummy.position, dummy.quaternion, dummy.scale);
    const top = dummy.position.clone();
    top.y = dummy.scale.y + 0.4;
    linePositions.push(top.x, top.y, top.z, 0, 12.8, 0);
    pointPositions.push(top.x, top.y, top.z);
  }
  const lineGeometry = new THREE.BufferGeometry();
  lineGeometry.setAttribute('position', new THREE.Float32BufferAttribute(linePositions, 3));
  const lines = new THREE.LineSegments(
    lineGeometry,
    new THREE.LineBasicMaterial({ color: 0x68e4ce, transparent: true, opacity: 0.28 })
  );
  city.add(lines);

  const pointGeometry = new THREE.BufferGeometry();
  pointGeometry.setAttribute('position', new THREE.Float32BufferAttribute(pointPositions, 3));
  const points = new THREE.Points(
    pointGeometry,
    new THREE.PointsMaterial({ color: 0xc8fff1, size: 0.5, sizeAttenuation: true, transparent: true, opacity: 0.85 })
  );
  city.add(points);

  const beaconCount = 28;
  const beacons = new THREE.InstancedMesh(
    new THREE.SphereGeometry(0.26, 10, 10),
    new THREE.MeshBasicMaterial({ color: 0x9cf3df }),
    beaconCount
  );
  const beaconSeeds = [];
  for (let index = 0; index < beaconCount; index += 1) {
    beaconSeeds.push({
      angle: (index / beaconCount) * Math.PI * 2,
      radius: 15 + rand() * 20,
      y: 3 + rand() * 12,
      speed: 0.1 + rand() * 0.17
    });
  }
  city.add(beacons);

  let inView = true;
  let pointerX = 0;
  let pointerY = 0;
  let scrollProgress = 0;
  let frameId = 0;
  let lastFrame = 0;
  let elapsed = 0;

  const renderFrame = (time) => {
    if (contextLost) return;
    try {
      city.rotation.y = -0.2 + scrollProgress * 0.55 + pointerX * 0.12 + time * 0.014;
      city.rotation.x = pointerY * 0.025;
      hub.rotation.z = time * 0.2;
      rim.intensity = reduced ? 26 : 26 + Math.sin(time * 1.5) * 3;
      points.material.opacity = reduced ? 0.85 : 0.74 + Math.sin(time * 1.8) * 0.12;
      beaconSeeds.forEach((seed, index) => {
        const angle = seed.angle + time * seed.speed;
        dummy.position.set(
          Math.cos(angle) * seed.radius,
          seed.y + (reduced ? 0 : Math.sin(time * 1.25 + index) * 0.4),
          Math.sin(angle) * seed.radius
        );
        dummy.scale.setScalar(reduced ? 0.85 : 0.82 + Math.sin(time * 2 + index) * 0.15);
        dummy.rotation.set(0, 0, 0);
        dummy.updateMatrix();
        beacons.setMatrixAt(index, dummy.matrix);
      });
      beacons.instanceMatrix.needsUpdate = true;
      renderer.render(scene, camera);
      canvas.style.display = 'block';
      if (fallback) fallback.style.display = 'none';
      window.__SMART_CITY_READY__ = true;
      window.__SMART_CITY_STATE__ = reduced ? 'static' : 'ready';
    } catch (error) {
      contextLost = true;
      fail();
    }
  };

  const canAnimate = () => !reduced && inView && !document.hidden && !contextLost;
  const stop = () => {
    if (frameId) window.cancelAnimationFrame(frameId);
    frameId = 0;
    lastFrame = 0;
  };
  const frame = (now) => {
    frameId = 0;
    if (!canAnimate()) return;
    const delta = lastFrame ? Math.min((now - lastFrame) / 1000, 0.05) : 0;
    lastFrame = now;
    elapsed += delta;
    renderFrame(elapsed);
    if (canAnimate()) frameId = window.requestAnimationFrame(frame);
  };
  const start = () => {
    if (contextLost) return;
    if (reduced) {
      renderFrame(0);
      return;
    }
    if (canAnimate() && !frameId) {
      lastFrame = performance.now();
      frameId = window.requestAnimationFrame(frame);
    }
  };

  const resize = () => {
    if (!container || contextLost) return;
    const rect = container.getBoundingClientRect();
    const width = Math.max(1, Math.floor(rect.width));
    const height = Math.max(1, Math.floor(rect.height));
    const mobile = width < 600;
    const pixelRatio = Math.min(window.devicePixelRatio || 1, mobile ? 1.35 : 1.75);
    renderer.setPixelRatio(pixelRatio);
    renderer.setSize(width, height, false);
    renderer.shadowMap.enabled = !mobile;
    key.castShadow = !mobile;

    const aspect = width / height;
    const distanceScale = aspect < 1 ? 1.22 : aspect < 1.3 ? 1.08 : 1;
    camera.aspect = aspect;
    camera.fov = aspect < 1 ? 48 : 40;
    camera.position.set(38 * distanceScale, 27 * distanceScale, 46 * distanceScale);
    camera.lookAt(target);
    camera.updateProjectionMatrix();
    renderFrame(reduced ? 0 : elapsed);
  };

  const onPointer = (event) => {
    const rect = canvas.getBoundingClientRect();
    pointerX = THREE.MathUtils.clamp(((event.clientX - rect.left) / Math.max(1, rect.width)) * 2 - 1, -1, 1);
    pointerY = THREE.MathUtils.clamp(((event.clientY - rect.top) / Math.max(1, rect.height)) * 2 - 1, -1, 1);
  };
  const onScroll = () => {
    const hero = document.getElementById('hero');
    if (!hero) return;
    const rect = hero.getBoundingClientRect();
    scrollProgress = THREE.MathUtils.clamp(-rect.top / Math.max(1, rect.height), 0, 1);
  };

  if ('ResizeObserver' in window) {
    const resizeObserver = new ResizeObserver(resize);
    resizeObserver.observe(container);
  } else {
    window.addEventListener('resize', resize, { passive: true });
  }

  if ('IntersectionObserver' in window) {
    const visibilityObserver = new IntersectionObserver((entries) => {
      inView = entries[0]?.isIntersecting ?? false;
      if (inView) start();
      else stop();
    }, { threshold: 0.06 });
    visibilityObserver.observe(canvas);
  }

  if (!reduced) {
    container.addEventListener('pointermove', onPointer, { passive: true });
    window.addEventListener('scroll', onScroll, { passive: true });
    onScroll();
  }
  document.addEventListener('visibilitychange', () => {
    if (document.hidden) stop();
    else start();
  });
  window.addEventListener('pagehide', stop);
  window.addEventListener('pageshow', start);
  canvas.addEventListener('webglcontextlost', (event) => {
    event.preventDefault();
    contextLost = true;
    stop();
    fail();
  }, false);
  canvas.addEventListener('webglcontextrestored', () => {
    contextLost = false;
    canvas.style.display = 'block';
    resize();
    start();
  }, false);

  resize();
  start();
})();

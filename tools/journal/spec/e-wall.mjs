// The same wall twice, at a larger scale, mirrored so the room lies between them: a diagram. Left, as built: 2 cm
// render, 20 cm hollow concrete block (its cores shown), 2 cm gypsum plaster, U ≈ 2.7 W/m²K. Right, the same wall with
// 8 cm of expanded polystyrene fixed outside under a thin render, U ≈ 0.38. The dashed lines are heat on its way out on
// a winter night, their lengths roughly to the heat each lets through (62 and 9 W per m² at −2 °C out, 21 °C in).
const zig = (x, y, len, depth, step) => { const p = []; let i = 0; for (let s = 0; s <= len + 1e-9; s += step, i++) p.push(+(x + (i % 2 ? depth : 0)).toFixed(3), +(y + s).toFixed(3)); return p; };
const block = (x) => [[x, 0, 0.2, 1.2], [x + 0.04, 0.08, 0.12, 0.44], [x + 0.04, 0.68, 0.12, 0.44]];
export default {
  fs: 4.2,
  scale: false,
  levelX: 0,
  cut: [
    [0, 0, 0.02, 1.2], ...block(0.02), [0.22, 0, 0.02, 1.2],          // as built
    [1.0, 0, 0.02, 1.2], ...block(1.02), [1.3, 0, 0.008, 1.2],         // insulated: plaster, block, EPS, render
  ],
  edge: [{ rect: [1.22, 0, 0.08, 1.2] }, zig(1.22, 0, 1.2, 0.08, 0.05)],
  over: [
    [0, 0.3, -0.36, 0.3], [0, 0.6, -0.36, 0.6], [0, 0.9, -0.36, 0.9],
    [1.308, 0.3, 1.375, 0.3], [1.308, 0.6, 1.375, 0.6], [1.308, 0.9, 1.375, 0.9],
  ],
  rooms: [
    [-0.2, 0.72, '−2 °C'], [0.62, 0.72, '21 °C'], [1.385, 0.72, '−2 °C'],
    [0.12, -0.1, '1 · U 2.7'], [1.15, -0.1, '2 · U 0.38'],
  ],
};

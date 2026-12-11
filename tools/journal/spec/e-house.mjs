// A two-storey house of the usual Kurdistan kind, in section: a diagram, not a survey. Walls of 20 cm hollow concrete
// block rendered both sides (24 cm), floor and roof slabs of 20 cm reinforced concrete. The left half is built as most
// houses in the Region are, with nothing added; the right half has 8 cm of insulation outside the wall and 10 cm over
// the roof slab (the zigzag). The dashed arrows are heat leaving in winter, drawn in proportion to the U-values:
// about 2.7 (wall) and 3.6 (roof) W/m²K without, about 0.38 and 0.31 with (block and slab values after the Napier
// repository study cited in the essay; EPS/XPS at 0.035 W/mK).
const zig = (x, y, len, depth, step, vertical) => {
  const pts = []; let i = 0;
  for (let s = 0; s <= len + 1e-9; s += step, i++) {
    const off = i % 2 ? depth : 0;
    if (vertical) pts.push(+(x + off).toFixed(3), +(y + s).toFixed(3)); else pts.push(+(x + s).toFixed(3), +(y + off).toFixed(3));
  }
  return pts;
};
export default {
  fs: 22,
  cut: [
    [-2.0, -0.6, 14.1, 0.6],                          // the ground and the floor on it
    [0, 0, 0.24, 7.1], [9.76, 0, 0.24, 7.1],           // the outer walls, up to the parapet
    [0.24, 3.2, 9.52, 0.2], [0.24, 6.4, 9.52, 0.2],    // first floor and roof slabs
  ],
  edge: [
    // the insulation on the right half: outside the wall, over the roof, round the parapet
    { rect: [10.0, -0.3, 0.08, 7.4] }, zig(10.0, -0.3, 7.4, 0.08, 0.16, true),
    { rect: [5.0, 6.6, 4.76, 0.1] }, zig(5.0, 6.6, 4.76, 0.1, 0.16, false),
    // the screed over the roof, both halves
    [0.24, 6.6, 5.0, 6.6], [5.0, 6.7, 9.76, 6.7],
  ],
  win: [[1.4, 0.9, 1.4, 1.5, 0, 1, 0], [7.2, 0.9, 1.4, 1.5, 0, 1, 0], [1.4, 4.1, 1.4, 1.5, 0, 1, 0], [7.2, 4.1, 1.4, 1.5, 0, 1, 0]],
  steps: [[3.6, 0, 0.3, 0.178, 18, 1]],
  over: [
    [5.0, -0.6, 5.0, 9.6],                                              // the split
    // heat out, left: long; right: short (roughly the U-values to one scale)
    [1.2, 6.6, 1.2, 9.2], [2.6, 6.6, 2.6, 9.2], [4.0, 6.6, 4.0, 9.2],
    [6.2, 6.7, 6.2, 7.0], [7.6, 6.7, 7.6, 7.0], [9.0, 6.7, 9.0, 7.0],
    [0, 1.8, -1.9, 1.8], [0, 5.0, -1.9, 5.0],
    [10.08, 1.8, 10.35, 1.8], [10.08, 5.0, 10.35, 5.0],
  ],
  rooms: [
    [2.1, 2.75, '@room'], [7.9, 2.75, '@room'], [2.1, 5.95, '@room'], [7.9, 5.95, '@room'],
    [2.5, 9.4, 'U 3.6'], [7.5, 7.3, 'U 0.31'], [-1.1, 2.05, 'U 2.7'], [11.1, 2.05, 'U 0.38'],
    [2.5, 10.1, '1'], [7.5, 10.1, '2'],
  ],
  levels: [[0, '±0.00'], [3.4, '+3.40'], [6.6, '+6.60']],
  levelX: -3.4,
};

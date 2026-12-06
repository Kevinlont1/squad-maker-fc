// EA's interne positie-ID's (zoals de webapp ze in het item-model gebruikt) naar
// de positiecodes van Squad Maker FC. De ID's met een * zijn geverifieerd tegen
// EA's eigen JSON (die strings geeft); de rest volgt EA's vaste nummering.
// Zijposities die de app niet apart kent (RCB, LCM, ...) vallen op hun hoofdpositie.
const EA_POSITION_IDS = {
  0: 'GK', // *
  1: 'CB', // SW
  2: 'RWB',
  3: 'RB', // *
  4: 'CB', // RCB
  5: 'CB', // *
  6: 'CB', // LCB
  7: 'LB', // *
  8: 'LWB',
  9: 'CDM', // RDM
  10: 'CDM', // *
  11: 'CDM', // LDM
  12: 'RM', // *
  13: 'CM', // RCM
  14: 'CM', // *
  15: 'CM', // LCM
  16: 'LM', // *
  17: 'CAM', // RAM
  18: 'CAM', // *
  19: 'CAM', // LAM
  20: 'CF', // RF
  21: 'CF',
  22: 'CF', // LF
  23: 'RW', // *
  24: 'ST', // RS
  25: 'ST', // *
  26: 'ST', // LS
  27: 'LW', // *
};

const APP_POSITIONS = ['GK', 'CB', 'LB', 'RB', 'LWB', 'RWB', 'CDM', 'CM', 'CAM', 'LM', 'RM', 'LW', 'RW', 'CF', 'ST'];

/** Zet een EA-positie (ID of al een string) om naar een app-code, of null als onbekend. */
function toPositionCode(value) {
  if (typeof value === 'string') {
    const code = value.toUpperCase();
    return APP_POSITIONS.includes(code) ? code : null;
  }
  return EA_POSITION_IDS[value] || null;
}

module.exports = { EA_POSITION_IDS, APP_POSITIONS, toPositionCode };

const ELWYNN = 1429;
const LINEN_CLOTH = 2589;
const COARSE_THREAD = 2320;
const LINEN_BANDAGE = 1251;
const LINEN_BANDAGE_RECIPE = 3275;
const FIRST_AID = 129;
const SKINNING_CAST = 8613;
const STONETUSK_BOAR = 113;
const VENDOR = 77;
const AUCTION = 1;

/**
 * One session of the lines the sales rule reads (docs/DESIGN.md, Sales and holdings), for a character that shares
 * `loot`, `economy` and `names` and sends no `imports` part: one skinning gather of 20 Linen Cloth, which is also
 * looted, 5 sold to a vendor, 10 posted and sold at auction with its notice and its seller invoice, 3 more crafted, and
 * a vendor list that asks 60 copper for 2 Linen Cloth, 10 copper for a Coarse Thread and 100 copper for a Linen Cloth
 * bought with items, which gives no price. The rule credits 125 copper to the vendor and 4750 to the auction, holds 5
 * looted and 3 crafted units, and the list gives 30 copper for a Linen Cloth and 10 for a Coarse Thread. One Linen
 * Bandage is crafted from a recipe that needs one Linen Cloth, which no auction prices: the reagent costs the vendor's
 * 30 copper.
 */
export const SALES_LINES = [
  [0, "S", "1.15.8", "PRIEST", "Human", 3, "Alliance", "0.9.0", 1, "Forever", 1, 11508, 300, 1400, 120, 60],
  [100, "Z", ELWYNN, 0, "none", 0, "Elwynn Forest", "Northshire Valley"],
  [150, "P", ELWYNN, 4450, 6060, 0],
  [200, "C", SKINNING_CAST, 1.5],
  [250, "IN", LINEN_BANDAGE, "Linen Bandage"],
  [250, "SN", LINEN_BANDAGE_RECIPE, "Linen Bandage"],
  [260, "II", LINEN_BANDAGE, 7, 0, "", 1, 1, 60, 0, 20],
  [261, "IQ", LINEN_BANDAGE, 1],
  [270, "RQ", LINEN_BANDAGE_RECIPE, LINEN_BANDAGE, 1, 1, `${LINEN_CLOTH}:1`, 0, 1],
  [500, "IN", LINEN_CLOTH, "Linen Cloth"],
  [950, "LO", "c", STONETUSK_BOAR, 1, `${LINEN_CLOTH}x20`, 1],
  [1000, "I", LINEN_CLOTH, 20, "l", "", ""],
  [2000, "I", LINEN_CLOTH, -5, "v", VENDOR, 25],
  [3000, "I", LINEN_CLOTH, -10, "a", "", ""],
  [3100, "AU", "p", AUCTION, LINEN_CLOTH, 10, 500, 500, 12, 0],
  [4000, "I", LINEN_CLOTH, 3, "c", "", ""],
  [5000, "AU", "s", AUCTION, LINEN_CLOTH, 10, 0, 0, 0, 0],
  [5500, "AV", "seller", "Linen Cloth", 10, 5000, 5000, 100, 250, "t"],
  [6000, "VS", VENDOR, 3, `${LINEN_CLOTH}:60:2:-1:,2678:100:1:5:i${LINEN_CLOTH}x2,${COARSE_THREAD}:10:1:-1:`],
  [7000, "TS", 1, FIRST_AID, "First Aid", 1, 75, 0, ""],
  [7100, "CB", LINEN_BANDAGE_RECIPE],
  [8000, "CR", LINEN_BANDAGE, 1, 0, 0, LINEN_BANDAGE_RECIPE, "", "", "", "", "", "", 0],
  [8100, "CS", 0],
  [8200, "TS", 0],
  [9000, "ES"],
];

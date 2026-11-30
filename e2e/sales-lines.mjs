const LINEN_CLOTH = 2589;
const COARSE_THREAD = 2320;
const VENDOR = 77;
const AUCTION = 1;

/**
 * One session of the lines the sales rule reads (docs/DESIGN.md, Sales and holdings), for a character that shares
 * `loot`, `economy` and `names` and sends no `imports` part: 20 Linen Cloth looted, 5 sold to a vendor, 10 posted and
 * sold at auction with its notice and its seller invoice, 3 more crafted, and a vendor list that asks 60 copper for 2
 * Linen Cloth, 10 copper for a Coarse Thread and 100 copper for a Linen Cloth bought with items, which gives no price.
 * The rule credits 125 copper to the vendor and 4750 to the auction, holds 5 looted and 3 crafted units, and the list
 * gives 30 copper for a Linen Cloth and 10 for a Coarse Thread.
 */
export const SALES_LINES = [
  [500, "IN", LINEN_CLOTH, "Linen Cloth"],
  [1000, "I", LINEN_CLOTH, 20, "l", "", ""],
  [2000, "I", LINEN_CLOTH, -5, "v", VENDOR, 25],
  [3000, "I", LINEN_CLOTH, -10, "a", "", ""],
  [3100, "AU", "p", AUCTION, LINEN_CLOTH, 10, 500, 500, 12, 0],
  [4000, "I", LINEN_CLOTH, 3, "c", "", ""],
  [5000, "AU", "s", AUCTION, LINEN_CLOTH, 10, 0, 0, 0, 0],
  [5500, "AV", "seller", "Linen Cloth", 10, 5000, 5000, 100, 250, "t"],
  [6000, "VS", VENDOR, 3, `${LINEN_CLOTH}:60:2:-1:,2678:100:1:5:i${LINEN_CLOTH}x2,${COARSE_THREAD}:10:1:-1:`],
];

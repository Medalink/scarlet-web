/**
 * A stand-in for Discord's webhook endpoint, for e2e/discord.mjs. It runs in the dev tools container, on the network
 * of the web and Horizon containers, and appends one JSON line for each POST to the file it is given.
 *
 *   node e2e/discord-capture.mjs <port> <file>
 *
 * The token of the address picks the answer: a token holding "gone" answers 404, one holding "denied" answers 401, one
 * holding "limited" answers 429 with Retry-After 2 to its first POST and 204 to every one after, and any other
 * answers 204 as Discord does.
 */

import fs from "node:fs";
import http from "node:http";

const [port, file] = [Number(process.argv[2]), process.argv[3]];
const WEBHOOK = /^\/api\/webhooks\/\d+\/([A-Za-z0-9_-]+)$/;
const limited = new Set();

http
  .createServer((request, response) => {
    const chunks = [];
    request.on("data", (chunk) => chunks.push(chunk));
    request.on("end", () => {
      const token = WEBHOOK.exec(request.url ?? "")?.[1] ?? null;
      const body = Buffer.concat(chunks).toString("utf8");
      let status = 204;
      if (request.method !== "POST" || token === null) status = 404;
      else if (token.includes("gone")) status = 404;
      else if (token.includes("denied")) status = 401;
      else if (token.includes("limited") && !limited.has(body)) {
        limited.add(body);
        status = 429;
      }
      fs.appendFileSync(file, JSON.stringify({ at: Date.now(), status, path: request.url, agent: request.headers["user-agent"], type: request.headers["content-type"], body: JSON.parse(body || "null") }) + "\n");
      response.writeHead(status, status === 429 ? { "Retry-After": "2", "Content-Type": "application/json" } : {});
      response.end(status === 429 ? JSON.stringify({ message: "You are being rate limited.", retry_after: 2 }) : "");
    });
  })
  .listen(port, "0.0.0.0");

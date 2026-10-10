import express, { type Express } from "express";
import cors from "cors";
import cookieParser from "cookie-parser";
import pinoHttp from "pino-http";
import router from "./routes";
import { logger } from "./lib/logger";

const app: Express = express();

const defaultAllowedOrigins = [
  "https://www.currycontrols.com",
  "https://currycontrols.com",
  ...(process.env.NODE_ENV === "production"
    ? []
    : [
        "http://localhost:23073",
        "http://localhost:5173",
        "http://127.0.0.1:23073",
        "http://127.0.0.1:5173",
      ]),
];
const allowedOrigins = new Set([
  ...defaultAllowedOrigins,
  ...(process.env.ANALYTICS_ALLOWED_ORIGINS ?? "")
    .split(",")
    .map((origin) => origin.trim().replace(/\/+$/, ""))
    .filter(Boolean),
]);

app.use(
  pinoHttp({
    logger,
    serializers: {
      req(req) {
        return {
          id: req.id,
          method: req.method,
          url: req.url?.split("?")[0],
        };
      },
      res(res) {
        return {
          statusCode: res.statusCode,
        };
      },
    },
  }),
);
app.use(
  cors({
    credentials: true,
    origin(origin, callback) {
      // Requests without an Origin header include same-origin calls and
      // server-to-server health checks. Cross-origin browser calls must come
      // from an explicitly approved site origin.
      if (!origin || allowedOrigins.has(origin.replace(/\/+$/, ""))) {
        callback(null, true);
      } else {
        callback(null, false);
      }
    },
  }),
);
app.use(cookieParser());
app.use(express.json());
// navigator.sendBeacon can deliver a JSON payload labelled text/plain, so the
// analytics collector accepts that shape too and parses it in the route.
app.use(express.text({ type: ["text/plain", "application/csp-report"], limit: "64kb" }));
app.use(express.urlencoded({ extended: true }));

app.use("/api", router);

export default app;

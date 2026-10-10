import crypto from "node:crypto";
import type { NextFunction, Request, Response } from "express";

export const ANALYTICS_SESSION_COOKIE = "cc_analytics_session";
const SESSION_TTL_MS = 8 * 60 * 60 * 1000;
const productionCookie = process.env.NODE_ENV === "production";

function secret(name: string): string | null {
  const value = process.env[name]?.trim();
  return value ? value : null;
}

export function analyticsAuthConfigured(): boolean {
  return Boolean(secret("ANALYTICS_ADMIN_PASSWORD") && secret("SESSION_SECRET"));
}

function safeEqual(left: string, right: string): boolean {
  const a = Buffer.from(left);
  const b = Buffer.from(right);
  return a.length === b.length && crypto.timingSafeEqual(a, b);
}

function encode(value: string): string {
  return Buffer.from(value, "utf8").toString("base64url");
}

function sign(value: string): string {
  return crypto
    .createHmac("sha256", secret("SESSION_SECRET") ?? "")
    .update(value)
    .digest("base64url");
}

function createSessionToken(): string {
  const payload = encode(JSON.stringify({ exp: Date.now() + SESSION_TTL_MS }));
  return `${payload}.${sign(payload)}`;
}

function hasValidSession(req: Request): boolean {
  const token = req.cookies?.[ANALYTICS_SESSION_COOKIE];
  if (typeof token !== "string") return false;

  const [payload, signature] = token.split(".");
  if (!payload || !signature || !safeEqual(signature, sign(payload))) return false;

  try {
    const decoded = JSON.parse(Buffer.from(payload, "base64url").toString("utf8")) as { exp?: unknown };
    return typeof decoded.exp === "number" && decoded.exp > Date.now();
  } catch {
    return false;
  }
}

export function setAnalyticsSession(res: Response): void {
  res.cookie(ANALYTICS_SESSION_COOKIE, createSessionToken(), {
    httpOnly: true,
    // The cPanel site and the public API are different origins. `none` is
    // required for the browser to send this session on those credentialed
    // requests; production HTTPS makes the cookie secure.
    sameSite: productionCookie ? "none" : "lax",
    secure: productionCookie,
    maxAge: SESSION_TTL_MS,
    path: "/api/analytics",
  });
}

export function clearAnalyticsSession(res: Response): void {
  res.clearCookie(ANALYTICS_SESSION_COOKIE, {
    httpOnly: true,
    sameSite: productionCookie ? "none" : "lax",
    secure: productionCookie,
    path: "/api/analytics",
  });
}

export function checkAnalyticsPassword(password: unknown): boolean {
  const configured = secret("ANALYTICS_ADMIN_PASSWORD");
  if (typeof password !== "string" || !configured) return false;
  return safeEqual(password, configured);
}

export function requireAnalyticsAuth(req: Request, res: Response, next: NextFunction): void {
  if (!analyticsAuthConfigured()) {
    res.status(503).json({ error: "Analytics authentication is not configured" });
    return;
  }

  if (!hasValidSession(req)) {
    res.status(401).json({ error: "Analytics login required" });
    return;
  }

  next();
}

export function isAnalyticsSessionValid(req: Request): boolean {
  return analyticsAuthConfigured() && hasValidSession(req);
}
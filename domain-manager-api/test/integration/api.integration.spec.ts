import axios from "axios";

const BASE_URL = process.env.API_URL || "http://localhost:3000";
const API_TOKEN = process.env.API_TOKEN;

const describeIfVps = BASE_URL && API_TOKEN ? describe : describe.skip;

describeIfVps("Domain Manager API - Integration", () => {
  const http = axios.create({
    baseURL: BASE_URL,
    headers: { Authorization: `Bearer ${API_TOKEN}` },
    timeout: 15_000,
  });

  it("health check", async () => {
    const { status, data } = await http.get("/health");
    expect(status).toBe(200);
    expect(data).toMatchObject({ ok: true });
  });

  it("admin login returns token", async () => {
    const { data } = await http.post("/admin/login", {
      user: process.env.ADMIN_USER || "admin",
      password: process.env.ADMIN_PASSWORD || "change-me",
    });
    expect(data).toHaveProperty("token");
  });
});
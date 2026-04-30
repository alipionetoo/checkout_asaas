import { jest } from "@jest/globals";

describe("Domain Manager API - Unit", () => {
  it("sanity check: environment loads", () => {
    expect(true).toBe(true);
  });

  it("PORT env variable is numeric", () => {
    const port = process.env.PORT || "3000";
    expect(Number(port)).not.toBeNaN();
  });

  it("DATABASE_URL is set or has default", () => {
    const url = process.env.DATABASE_URL || "postgresql://localhost:5432/test";
    expect(url).toContain("postgresql");
  });
});
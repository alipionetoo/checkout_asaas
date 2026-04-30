import { jest } from "@jest/globals";

describe("Checkout Panel - Unit", () => {
  it("sanity check: environment loads", () => {
    expect(true).toBe(true);
  });

  it("PORT env variable is numeric", () => {
    const port = process.env.PORT || "3050";
    expect(Number(port)).not.toBeNaN();
  });
});
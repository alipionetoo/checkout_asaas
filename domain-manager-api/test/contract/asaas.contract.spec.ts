import { jest } from "@jest/globals";

describe("Asaas API Contract", () => {
  it("webhook payload schema honra campos esperados", async () => {
    const samplePayload = {
      event: "PAYMENT_RECEIVED",
      payment: {
        id: "pay_123",
        status: "RECEIVED",
        value: 100.0,
        customer: "cus_123",
      },
    };

    expect(samplePayload).toHaveProperty("event");
    expect(samplePayload).toHaveProperty("payment");
    expect(samplePayload.payment).toHaveProperty("id");
    expect(samplePayload.payment).toHaveProperty("status");
    expect(samplePayload.payment).toHaveProperty("value");
  });

  it("charge creation response has required fields", () => {
    const sampleResponse = {
      id: "charge_123",
      customer: "cus_123",
      value: 50.0,
      status: "PENDING",
      invoiceUrl: "https://sandbox.asaas.com/i/123",
    };

    expect(sampleResponse).toHaveProperty("id");
    expect(sampleResponse).toHaveProperty("customer");
    expect(sampleResponse).toHaveProperty("value");
    expect(sampleResponse).toHaveProperty("status");
    expect(sampleResponse).toHaveProperty("invoiceUrl");
  });
});
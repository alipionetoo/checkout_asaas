import "dotenv/config";

if (process.env.TEST_TYPE === "integration" || process.env.TEST_TYPE === "e2e") {
  jest.setTimeout(30_000);
}

beforeAll(() => {
  if (process.env.TEST_TYPE !== "e2e") {
    jest.spyOn(console, "log").mockImplementation(() => {});
    jest.spyOn(console, "info").mockImplementation(() => {});
  }
});

afterAll(() => {
  jest.restoreAllMocks();
});
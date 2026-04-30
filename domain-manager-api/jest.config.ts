import type { Config } from "jest";

const config: Config = {
  preset: "ts-jest",
  testEnvironment: "node",
  roots: ["<rootDir>/test"],
  testMatch: [
    "**/unit/**/*.spec.ts",
    "**/integration/**/*.integration.spec.ts",
    "**/contract/**/*.contract.spec.ts",
    "**/e2e/**/*.e2e.spec.ts",
  ],
  collectCoverageFrom: ["src/**/*.ts", "!src/**/*.d.ts"],
  coverageThreshold: {
    global: { lines: 80, functions: 80, branches: 70 },
  },
  setupFilesAfterFramework: ["<rootDir>/test/setup.ts"],
};

export default config;
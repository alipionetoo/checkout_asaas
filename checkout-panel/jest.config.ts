import type { Config } from "jest";

const config: Config = {
  preset: "ts-jest",
  testEnvironment: "jsdom",
  roots: ["<rootDir>/test"],
  testMatch: [
    "**/unit/**/*.spec.ts",
    "**/unit/**/*.spec.tsx",
    "**/integration/**/*.integration.spec.ts",
    "**/contract/**/*.contract.spec.ts",
    "**/e2e/**/*.e2e.spec.ts",
  ],
  collectCoverageFrom: ["src/**/*.{ts,tsx}", "!src/**/*.d.ts"],
  coverageThreshold: {
    global: { lines: 80, functions: 80, branches: 70 },
  },
  setupFilesAfterFramework: ["<rootDir>/test/setup.ts"],
  moduleNameMapper: {
    "^@/(.*)$": "<rootDir>/src/$1",
  },
};

export default config;
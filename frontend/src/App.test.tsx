import { HttpResponse, http } from "msw";
import { describe, expect, it } from "vitest";
import { problem } from "@/test/mocks/problem";
import { server } from "@/test/mocks/server";
import { render, screen, waitFor } from "@/test/utils";
import App from "./App";

const signedIn = (): void =>
  server.use(
    http.get("*/api/internal/v1/auth/me", () =>
      HttpResponse.json({
        data: {
          id: "u1",
          username: "pavel",
          name: "Pavel",
          email: null,
          roles: ["ROLE_USER"],
        },
      }),
    ),
  );

describe("App routing", () => {
  it("sends an anonymous visitor (401 from /auth/me) to the login page", async () => {
    window.history.pushState(null, "", "/stock");
    render(<App />);

    await waitFor(() => expect(window.location.pathname).toBe("/login"));
    expect(
      await screen.findByLabelText("Имя пользователя"),
    ).toBeInTheDocument();
  });

  it("shows a retry screen, not the login page, when /auth/me fails with a 500", async () => {
    server.use(
      http.get("*/api/internal/v1/auth/me", () =>
        problem(500, "INTERNAL_ERROR"),
      ),
    );
    window.history.pushState(null, "", "/stock");
    render(<App />);

    expect(
      await screen.findByText("Не удалось связаться с сервером."),
    ).toBeInTheDocument();
    expect(
      screen.getByRole("button", { name: "Повторить" }),
    ).toBeInTheDocument();
    expect(window.location.pathname).toBe("/stock");
    expect(screen.queryByLabelText("Имя пользователя")).not.toBeInTheDocument();
  });

  it("recovers from the retry screen once the server answers", async () => {
    let healthy = false;
    server.use(
      http.get("*/api/internal/v1/auth/me", () =>
        healthy
          ? HttpResponse.json({
              data: {
                id: "u1",
                username: "pavel",
                name: "Pavel",
                email: null,
                roles: ["ROLE_USER"],
              },
            })
          : problem(500, "INTERNAL_ERROR"),
      ),
    );
    window.history.pushState(null, "", "/nope");
    const { user } = render(<App />);

    const retry = await screen.findByRole("button", { name: "Повторить" });
    healthy = true;
    await user.click(retry);

    expect(await screen.findByText("Страница не найдена")).toBeInTheDocument();
  });

  it("renders the not-found page for an unknown URL, with a way back", async () => {
    signedIn();
    window.history.pushState(null, "", "/nope");
    render(<App />);

    expect(await screen.findByText("Страница не найдена")).toBeInTheDocument();
    expect(screen.getByRole("link", { name: "На главную" })).toHaveAttribute(
      "href",
      "/",
    );
  });
});

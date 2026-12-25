export default {
  async fetch(request, env) {
    const url = new URL(request.url);
    const target = new URL(url.pathname + url.search, env.PROXY_TARGET || "https://ksrguruji.vercel.app");
    
    const reqHeaders = new Headers(request.headers);
    reqHeaders.set("X-Forwarded-Host", url.hostname);
    reqHeaders.set("X-Forwarded-Proto", url.protocol.replace(":", ""));
    reqHeaders.set("X-Ksr-Origin-Host", url.hostname);
    reqHeaders.set("X-Ksr-Origin-Proto", url.protocol.replace(":", ""));
    
    const reqInit = {
      method: request.method,
      headers: reqHeaders,
      redirect: "follow"
    };
    
    if (request.method !== "GET" && request.method !== "HEAD") {
      reqInit.body = request.body;
    }
    
    try {
      const response = await fetch(target.toString(), reqInit);
      if (
        url.hostname &&
        url.hostname !== "ksrguruji.vercel.app" &&
        (url.pathname === "/robots.txt" || url.pathname === "/sitemap.xml")
      ) {
        const ct = (response.headers.get("content-type") || "").toLowerCase();
        if (ct.includes("text/plain") || ct.includes("xml")) {
          const rewritten = (await response.text()).replaceAll(
            "https://ksrguruji.vercel.app",
            `${url.protocol}//${url.hostname}`
          );
          const hdrs = new Headers(response.headers);
          hdrs.delete("content-length");
          return new Response(rewritten, { status: response.status, headers: hdrs });
        }
      }
      return response;
    } catch (err) {
      return new Response("KSR Guru Ji Proxy Error: " + err.message, { status: 502 });
    }
  }
};

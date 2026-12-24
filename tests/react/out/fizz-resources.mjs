import { Suspense, ViewTransition, use } from "react";
import { preconnect, prefetchDNS, preinit, preinitModule, preload, preloadModule } from "react-dom";
import { jsx, jsxs } from "react/jsx-runtime";
// tests/react/fizz/resources.jsx
const delay = (ms, value) => new Promise((resolve) => setTimeout(resolve, 5 * ms, value));
const W = ({ p, children }) => {
	use(p);
	return children;
};
const Css = ({ h, p = "low", ...rest }) => /* @__PURE__ */ jsx("link", {
	rel: "stylesheet",
	href: h,
	precedence: p,
	...rest
});
const metadata = () => /* @__PURE__ */ jsxs("div", { children: [
	"a",
	/* @__PURE__ */ jsx("title", { children: "t" }),
	"b",
	/* @__PURE__ */ jsx("meta", {
		name: "d",
		content: "x"
	}),
	/* @__PURE__ */ jsx("meta", { charSet: "utf-8" }),
	/* @__PURE__ */ jsx("meta", {
		name: "viewport",
		content: "v"
	}),
	/* @__PURE__ */ jsx("link", {
		rel: "canonical",
		href: "/c"
	}),
	"c",
	/* @__PURE__ */ jsx("link", {
		rel: "icon",
		href: "/i",
		onLoad: () => {}
	}),
	/* @__PURE__ */ jsx("meta", {
		itemProp: "x",
		content: "i"
	}),
	/* @__PURE__ */ jsxs("noscript", { children: [
		/* @__PURE__ */ jsx("meta", { name: "n" }),
		/* @__PURE__ */ jsx("link", {
			rel: "x",
			href: "y"
		}),
		/* @__PURE__ */ jsx("style", { children: "a" })
	] })
] });
const sheets = () => /* @__PURE__ */ jsxs("div", { children: [
	/* @__PURE__ */ jsx(Css, { h: "/a.css" }),
	/* @__PURE__ */ jsx(Css, {
		h: "/b.css",
		p: "high",
		media: "print"
	}),
	/* @__PURE__ */ jsx(Css, { h: "/a.css" }),
	/* @__PURE__ */ jsx(Css, { h: "/c.css" }),
	/* @__PURE__ */ jsx("link", {
		rel: "stylesheet",
		href: "/d.css"
	}),
	/* @__PURE__ */ jsx(Css, {
		h: "/e.css",
		disabled: true
	}),
	/* @__PURE__ */ jsx("link", {
		rel: "stylesheet",
		precedence: "low"
	}),
	"x"
] });
const sheetsDocument = () => /* @__PURE__ */ jsxs("html", { children: [/* @__PURE__ */ jsxs("head", { children: [/* @__PURE__ */ jsx(Css, { h: "/a.css" }), /* @__PURE__ */ jsx("link", {
	rel: "stylesheet",
	href: "/n.css"
})] }), /* @__PURE__ */ jsxs("body", { children: [
	/* @__PURE__ */ jsx(Css, {
		h: "/b.css",
		p: "z",
		crossOrigin: "anonymous"
	}),
	/* @__PURE__ */ jsx("style", {
		href: "s1",
		precedence: "low",
		children: "a{}"
	}),
	/* @__PURE__ */ jsx("style", {
		href: "s2",
		precedence: "low",
		children: "b{}"
	}),
	/* @__PURE__ */ jsx("style", {
		href: "s2",
		precedence: "low",
		children: "b{}"
	}),
	/* @__PURE__ */ jsx("style", {
		href: "s3",
		precedence: "new",
		dangerouslySetInnerHTML: { __html: "c{}" }
	})
] })] });
const sheetsInBoundary = () => {
	const p = delay(5);
	return /* @__PURE__ */ jsxs("main", { children: [
		/* @__PURE__ */ jsxs(Suspense, {
			fallback: "1",
			children: [/* @__PURE__ */ jsx(Css, { h: "/a.css" }), /* @__PURE__ */ jsx("p", { children: "x" })]
		}),
		/* @__PURE__ */ jsx(Suspense, {
			fallback: "2",
			children: /* @__PURE__ */ jsxs(W, {
				p,
				children: [
					/* @__PURE__ */ jsx(Css, { h: "/a.css" }),
					/* @__PURE__ */ jsx(Css, {
						h: "/late.css",
						media: "screen",
						crossOrigin: "",
						className: "q",
						"data-x": "<&",
						onLoad: null
					}),
					/* @__PURE__ */ jsx("p", { children: "y" }),
					/* @__PURE__ */ jsx("style", {
						href: "late",
						precedence: "low",
						children: "q{}"
					})
				]
			})
		}),
		/* @__PURE__ */ jsx(Suspense, {
			fallback: "3",
			children: /* @__PURE__ */ jsxs(W, {
				p,
				children: [/* @__PURE__ */ jsx(Css, { h: "/late.css" }), /* @__PURE__ */ jsx("style", {
					href: "late",
					precedence: "low",
					children: "q{}"
				})]
			})
		})
	] });
};
const sheetsLater = () => {
	const p = delay(5), q = delay(20);
	return /* @__PURE__ */ jsxs("main", { children: [/* @__PURE__ */ jsx(Suspense, {
		fallback: "2",
		children: /* @__PURE__ */ jsxs(W, {
			p,
			children: [/* @__PURE__ */ jsx(Css, { h: "/one.css" }), "1"]
		})
	}), /* @__PURE__ */ jsx(Suspense, {
		fallback: "3",
		children: /* @__PURE__ */ jsxs(W, {
			p: q,
			children: [
				/* @__PURE__ */ jsx(Css, { h: "/one.css" }),
				/* @__PURE__ */ jsx(Css, {
					h: "/two.css",
					p: "top"
				}),
				"2",
				/* @__PURE__ */ jsx("title", { children: "late" }),
				/* @__PURE__ */ jsx("meta", { name: "late" }),
				/* @__PURE__ */ jsx("script", {
					async: true,
					src: "/late.js"
				})
			]
		})
	})] });
};
const sheetsNested = () => {
	const p = delay(5), q = delay(15);
	return /* @__PURE__ */ jsx("main", { children: /* @__PURE__ */ jsx(Suspense, {
		fallback: "2",
		children: /* @__PURE__ */ jsxs(W, {
			p,
			children: [/* @__PURE__ */ jsx(Css, { h: "/one.css" }), /* @__PURE__ */ jsx(Suspense, {
				fallback: /* @__PURE__ */ jsx(Css, { h: "/fb.css" }),
				children: /* @__PURE__ */ jsxs(W, {
					p: q,
					children: [/* @__PURE__ */ jsx(Css, { h: "/in.css" }), "x"]
				})
			})]
		})
	}) });
};
const scripts = () => /* @__PURE__ */ jsxs("div", { children: [
	"a",
	/* @__PURE__ */ jsx("script", {
		async: true,
		src: "/a.js"
	}),
	"b",
	/* @__PURE__ */ jsx("script", {
		async: true,
		src: "/a.js"
	}),
	/* @__PURE__ */ jsx("script", {
		async: true,
		src: "/m.js",
		type: "module",
		crossOrigin: "anonymous"
	}),
	/* @__PURE__ */ jsx("script", { src: "/sync.js" }),
	/* @__PURE__ */ jsx("script", {
		async: true,
		src: "/ev.js",
		onLoad: () => {}
	}),
	/* @__PURE__ */ jsx("script", {
		async: true,
		src: ""
	})
] });
const images = () => /* @__PURE__ */ jsxs("div", { children: [
	Array.from({ length: 12 }, (_, i) => /* @__PURE__ */ jsx("img", { src: `/${i}.png` }, i)),
	/* @__PURE__ */ jsx("img", { src: "/0.png" }),
	/* @__PURE__ */ jsx("img", {
		src: "/11.png",
		fetchPriority: "high"
	}),
	/* @__PURE__ */ jsx("img", {
		src: "/l.png",
		loading: "lazy"
	}),
	/* @__PURE__ */ jsx("img", { src: "data:image/png,x" }),
	/* @__PURE__ */ jsx("img", {
		srcSet: "a 1x, b 2x",
		sizes: "10vw",
		src: "/s.png",
		crossOrigin: "anonymous"
	}),
	/* @__PURE__ */ jsx("img", {
		src: "/low.png",
		fetchPriority: "low"
	}),
	/* @__PURE__ */ jsx("picture", { children: /* @__PURE__ */ jsx("img", { src: "/p.png" }) }),
	/* @__PURE__ */ jsx("noscript", { children: /* @__PURE__ */ jsx("img", { src: "/ns.png" }) }),
	/* @__PURE__ */ jsx("img", {
		src: "/c.png",
		crossOrigin: "use-credentials",
		referrerPolicy: "origin"
	})
] });
const Hints = () => {
	prefetchDNS("//dns");
	prefetchDNS("//dns");
	preconnect("//con");
	preconnect("//con", { crossOrigin: "anonymous" });
	preconnect("//con", { crossOrigin: "x" });
	preload("/f.woff2", {
		as: "font",
		type: "font/woff2"
	});
	preload("/s.css", { as: "style" });
	preload("/s2.css", {
		as: "style",
		integrity: "i"
	});
	preload("/s.js", {
		as: "script",
		crossOrigin: "use-credentials",
		nonce: "n"
	});
	preload("/i.png", {
		as: "image",
		fetchPriority: "high"
	});
	preload("/i2.png", {
		as: "image",
		imageSrcSet: "q",
		imageSizes: "r"
	});
	preload("/v.mp4", { as: "video" });
	preload("/i.png", { as: "image" });
	preload("x");
	preloadModule("/mm.js");
	preloadModule("/mm.js", { as: "script" });
	preloadModule("/w.js", {
		as: "worker",
		integrity: "q"
	});
	preinit("/pi.css", {
		as: "style",
		precedence: "pp"
	});
	preinit("/pd.css", { as: "style" });
	preinit("/pi.js", {
		as: "script",
		fetchPriority: "high"
	});
	preinit("/s.js", { as: "script" });
	preinitModule("/pm.js");
	preinitModule("/mm.js", { as: "script" });
	return "h";
};
const hints = () => /* @__PURE__ */ jsxs("div", { children: [
	/* @__PURE__ */ jsx(Hints, {}),
	/* @__PURE__ */ jsx(Css, { h: "/s2.css" }),
	/* @__PURE__ */ jsx(Css, { h: "/s.css" }),
	/* @__PURE__ */ jsx("img", { src: "/i.png" })
] });
const hintsLate = () => {
	const p = delay(5);
	return /* @__PURE__ */ jsx("div", { children: /* @__PURE__ */ jsx(Suspense, {
		fallback: "f",
		children: /* @__PURE__ */ jsx(W, {
			p,
			children: /* @__PURE__ */ jsx(Hints, {})
		})
	}) });
};
const nonces = () => ({
	node: /* @__PURE__ */ jsxs("div", { children: [
		/* @__PURE__ */ jsx("script", {
			async: true,
			src: "/a.js",
			nonce: "x"
		}),
		/* @__PURE__ */ jsx("style", {
			href: "a",
			precedence: "b",
			nonce: "st",
			children: "a"
		}),
		/* @__PURE__ */ jsx("style", {
			href: "c",
			precedence: "b",
			children: "c"
		}),
		/* @__PURE__ */ jsx(Suspense, { children: /* @__PURE__ */ jsx(W, {
			p: delay(2),
			children: "x"
		}) })
	] }),
	options: {
		nonce: {
			script: "sc",
			style: "st"
		},
		bootstrapScriptContent: "x"
	}
});
const VT = ViewTransition;
const transitions = () => {
	const p = delay(5);
	return /* @__PURE__ */ jsxs("main", { children: [
		/* @__PURE__ */ jsxs(VT, { children: [/* @__PURE__ */ jsx("div", { children: "a" }), /* @__PURE__ */ jsx("p", { children: "b" })] }),
		/* @__PURE__ */ jsx(VT, {
			name: "n",
			default: "d",
			enter: "e",
			exit: {
				default: "x",
				back: "y"
			},
			share: "s",
			update: "none",
			children: /* @__PURE__ */ jsx("div", { children: "c" })
		}),
		/* @__PURE__ */ jsx(Suspense, {
			fallback: /* @__PURE__ */ jsx(VT, { children: /* @__PURE__ */ jsx("i", { children: "f" }) }),
			children: /* @__PURE__ */ jsx(VT, {
				name: "hero",
				children: /* @__PURE__ */ jsxs(W, {
					p,
					children: [/* @__PURE__ */ jsx("div", { children: "d" }), /* @__PURE__ */ jsx("div", { children: "e" })]
				})
			})
		}),
		/* @__PURE__ */ jsx(VT, { children: /* @__PURE__ */ jsx(Suspense, {
			fallback: /* @__PURE__ */ jsx("i", { children: "g" }),
			children: /* @__PURE__ */ jsx(W, {
				p,
				children: /* @__PURE__ */ jsx("b", { children: "h" })
			})
		}) })
	] });
};
const transitionImages = () => {
	const p = delay(5);
	return /* @__PURE__ */ jsxs(VT, { children: [/* @__PURE__ */ jsx(Suspense, {
		fallback: "q",
		children: /* @__PURE__ */ jsx(VT, { children: /* @__PURE__ */ jsx("img", { src: "/hero.png" }) })
	}), /* @__PURE__ */ jsx(Suspense, {
		fallback: "q",
		children: /* @__PURE__ */ jsx(W, {
			p,
			children: /* @__PURE__ */ jsx(VT, { children: /* @__PURE__ */ jsx("img", { src: "/hero2.png" }) })
		})
	})] });
};
const bootstrapDuplicates = () => ({
	node: /* @__PURE__ */ jsxs("div", { children: [/* @__PURE__ */ jsx("script", {
		async: true,
		src: "/a.js"
	}), /* @__PURE__ */ jsx("script", {
		async: true,
		src: "/m.js",
		type: "module"
	})] }),
	options: {
		bootstrapScripts: ["/a.js"],
		bootstrapModules: ["/m.js"]
	}
});
export { bootstrapDuplicates, hints, hintsLate, images, metadata, nonces, scripts, sheets, sheetsDocument, sheetsInBoundary, sheetsLater, sheetsNested, transitionImages, transitions };

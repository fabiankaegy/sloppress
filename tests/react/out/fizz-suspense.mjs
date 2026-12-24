import { Activity, Component, Suspense, createContext, lazy, memo, use, useContext, useId, useMemo, useState } from "react";
import { browser } from "react-dom";
import { Fragment, jsx, jsxs } from "react/jsx-runtime";
// tests/react/fizz/suspense.jsx
const delay = (ms, value) => new Promise((resolve) => setTimeout(resolve, 5 * ms, value));
const fail = (ms, message) => new Promise((_, reject) => setTimeout(() => reject(new Error(message)), 5 * ms));
const Read = ({ p, children }) => /* @__PURE__ */ jsxs("b", { children: [use(p), children] });
const Throw = ({ m }) => {
	throw new Error(m);
};
const Id = () => /* @__PURE__ */ jsx("i", { id: useId() });
const big = "lorem ipsum ".repeat(100);
const huge = "lorem ipsum ".repeat(1500);
const digest = (e) => "D-" + e.message + "\"<";
const ready = () => /* @__PURE__ */ jsxs("div", { children: [
	"a",
	/* @__PURE__ */ jsxs(Suspense, {
		fallback: "no",
		children: ["b", /* @__PURE__ */ jsx("p", { children: "c" })]
	}),
	"d",
	/* @__PURE__ */ jsx(Suspense, { children: "e" })
] });
const shellWaits = () => {
	const p = delay(5, "v");
	return /* @__PURE__ */ jsxs("div", { children: [
		"x",
		"y",
		/* @__PURE__ */ jsx(Read, {
			p,
			children: "z"
		}),
		"w",
		/* @__PURE__ */ jsx(Id, {})
	] });
};
const textAround = () => {
	const p = delay(5, "v");
	const T = () => use(p);
	return /* @__PURE__ */ jsxs("div", { children: [
		"a",
		/* @__PURE__ */ jsx(T, {}),
		"b",
		/* @__PURE__ */ jsx(T, {}),
		"c"
	] });
};
const simple = () => {
	const p = delay(5, "v");
	return /* @__PURE__ */ jsxs("div", { children: [
		/* @__PURE__ */ jsxs(Suspense, {
			fallback: /* @__PURE__ */ jsxs("i", { children: ["load", /* @__PURE__ */ jsx(Id, {})] }),
			children: [/* @__PURE__ */ jsx(Read, { p }), /* @__PURE__ */ jsx(Id, {})]
		}),
		/* @__PURE__ */ jsx(Id, {}),
		"after"
	] });
};
const several = () => {
	const p = delay(5, "one"), q = delay(15, "two"), r = delay(25, big);
	return /* @__PURE__ */ jsxs("main", { children: [/* @__PURE__ */ jsx(Suspense, {
		fallback: "1",
		children: /* @__PURE__ */ jsx(Read, { p })
	}), /* @__PURE__ */ jsxs(Suspense, {
		fallback: "2",
		children: [/* @__PURE__ */ jsx(Read, { p: q }), /* @__PURE__ */ jsx(Suspense, {
			fallback: "3",
			children: /* @__PURE__ */ jsx(Read, { p: r })
		})]
	})] });
};
const partial = () => {
	const p = delay(5, "one"), q = delay(20, "two"), r = delay(35, "three");
	return /* @__PURE__ */ jsx("main", { children: /* @__PURE__ */ jsxs(Suspense, {
		fallback: "1",
		children: [
			/* @__PURE__ */ jsx("p", { children: "first" }),
			/* @__PURE__ */ jsx(Read, { p }),
			/* @__PURE__ */ jsxs("section", { children: [
				/* @__PURE__ */ jsx(Read, { p: q }),
				"x",
				/* @__PURE__ */ jsx(Read, { p: r })
			] })
		]
	}) });
};
const fallbackWaits = () => {
	const p = delay(25, "content"), q = delay(5, "fallback");
	return /* @__PURE__ */ jsx("main", { children: /* @__PURE__ */ jsx(Suspense, {
		fallback: /* @__PURE__ */ jsx(Read, { p: q }),
		children: /* @__PURE__ */ jsx(Read, { p })
	}) });
};
const fallbackLate = () => {
	const p = delay(5, "content"), q = delay(25, "fallback");
	return /* @__PURE__ */ jsx("main", { children: /* @__PURE__ */ jsx(Suspense, {
		fallback: /* @__PURE__ */ jsx(Read, { p: q }),
		children: /* @__PURE__ */ jsx(Read, { p })
	}) });
};
const bigContent = () => /* @__PURE__ */ jsxs("main", { children: [
	/* @__PURE__ */ jsx(Suspense, {
		fallback: "f",
		children: /* @__PURE__ */ jsx("p", { children: big })
	}),
	/* @__PURE__ */ jsx(Suspense, {
		fallback: "g",
		children: /* @__PURE__ */ jsx("p", { children: huge })
	}),
	/* @__PURE__ */ jsx(Suspense, {
		fallback: "h",
		children: /* @__PURE__ */ jsx("p", { children: huge })
	}),
	"x"
] });
const bigNested = () => /* @__PURE__ */ jsx("main", { children: /* @__PURE__ */ jsxs(Suspense, {
	fallback: "f",
	children: [/* @__PURE__ */ jsx("p", { children: huge }), /* @__PURE__ */ jsxs(Suspense, {
		fallback: "g",
		children: [/* @__PURE__ */ jsx("p", { children: huge }), /* @__PURE__ */ jsx(Suspense, {
			fallback: "h",
			children: /* @__PURE__ */ jsx("p", { children: huge })
		})]
	})]
}) });
const chunkSize = () => ({
	node: /* @__PURE__ */ jsxs("main", { children: [/* @__PURE__ */ jsx(Suspense, {
		fallback: "f",
		children: /* @__PURE__ */ jsx("p", { children: big })
	}), /* @__PURE__ */ jsx(Suspense, {
		fallback: "g",
		children: /* @__PURE__ */ jsx("p", { children: big })
	})] }),
	options: { progressiveChunkSize: 1e3 }
});
const throws = () => ({
	node: /* @__PURE__ */ jsxs("div", { children: [/* @__PURE__ */ jsxs(Suspense, {
		fallback: /* @__PURE__ */ jsx("i", { children: "oops" }),
		children: [
			"a",
			/* @__PURE__ */ jsx(Throw, { m: "bad" }),
			"b"
		]
	}), "c"] }),
	options: { digest }
});
const throwsNoDigest = () => /* @__PURE__ */ jsxs("div", { children: [/* @__PURE__ */ jsx(Suspense, {
	fallback: /* @__PURE__ */ jsx("i", { children: "oops" }),
	children: /* @__PURE__ */ jsx("p", { children: /* @__PURE__ */ jsx(Throw, { m: "bad" }) })
}), "c"] });
const throwsLate = () => {
	const p = fail(5, "late");
	return {
		node: /* @__PURE__ */ jsxs("div", { children: [/* @__PURE__ */ jsxs(Suspense, {
			fallback: /* @__PURE__ */ jsx("i", { children: "oops" }),
			children: [
				"a",
				/* @__PURE__ */ jsx(Read, { p }),
				"b"
			]
		}), /* @__PURE__ */ jsx(Suspense, {
			fallback: "x",
			children: /* @__PURE__ */ jsx(Read, { p })
		})] }),
		options: { digest }
	};
};
const throwsLater = () => {
	const p = delay(5, "x"), q = fail(15, "late");
	return /* @__PURE__ */ jsx("div", { children: /* @__PURE__ */ jsxs(Suspense, {
		fallback: /* @__PURE__ */ jsx("i", { children: "oops" }),
		children: [
			"a",
			/* @__PURE__ */ jsx(Read, { p }),
			/* @__PURE__ */ jsx(Read, { p: q }),
			"b"
		]
	}) });
};
const throwsShell = () => /* @__PURE__ */ jsx("div", { children: /* @__PURE__ */ jsx(Throw, { m: "shell" }) });
const throwsShellLate = () => {
	const p = fail(5, "shell");
	return /* @__PURE__ */ jsxs("div", { children: [/* @__PURE__ */ jsx(Read, { p }), /* @__PURE__ */ jsx(Suspense, {
		fallback: "x",
		children: "y"
	})] });
};
const throwsFallback = () => {
	const p = delay(5, "x");
	return /* @__PURE__ */ jsx("div", { children: /* @__PURE__ */ jsx(Suspense, {
		fallback: "outer",
		children: /* @__PURE__ */ jsx(Suspense, {
			fallback: /* @__PURE__ */ jsx(Throw, { m: "fb" }),
			children: /* @__PURE__ */ jsx(Read, { p })
		})
	}) });
};
const throwsNested = () => /* @__PURE__ */ jsxs(Suspense, {
	fallback: "outer",
	children: [/* @__PURE__ */ jsx(Suspense, {
		fallback: "inner",
		children: /* @__PURE__ */ jsx(Throw, { m: "x" })
	}), "ok"]
});
const throwsValue = () => {
	const T = () => {
		throw "str";
	};
	const N = () => {
		throw null;
	};
	return /* @__PURE__ */ jsxs(Fragment, { children: [/* @__PURE__ */ jsx(Suspense, {
		fallback: "1",
		children: /* @__PURE__ */ jsx(T, {})
	}), /* @__PURE__ */ jsx(Suspense, {
		fallback: "2",
		children: /* @__PURE__ */ jsx(N, {})
	})] });
};
const B = ({ r }) => {
	use(browser(r));
	return "x";
};
const browserOnly = () => /* @__PURE__ */ jsx("div", { children: /* @__PURE__ */ jsxs(Suspense, {
	fallback: "b",
	children: ["a", /* @__PURE__ */ jsx(B, { r: "why" })]
}) });
const browserShell = () => /* @__PURE__ */ jsx("div", { children: /* @__PURE__ */ jsx(B, { r: () => "why" }) });
const lazyComponent = () => {
	const L = lazy(() => delay(5, { default: ({ a }) => /* @__PURE__ */ jsx("u", { children: a }) }));
	return /* @__PURE__ */ jsx("div", { children: /* @__PURE__ */ jsxs(Suspense, {
		fallback: "l",
		children: [/* @__PURE__ */ jsx(L, { a: "1" }), /* @__PURE__ */ jsx(L, { a: "2" })]
	}) });
};
const lazyFails = () => {
	const L = lazy(() => fail(5, "no module"));
	return /* @__PURE__ */ jsx("div", { children: /* @__PURE__ */ jsx(Suspense, {
		fallback: "l",
		children: /* @__PURE__ */ jsx(L, { a: "1" })
	}) });
};
const lazyMemo = () => {
	const L = lazy(() => delay(2, { default: memo(({ a }) => /* @__PURE__ */ jsx("u", { children: a })) }));
	return /* @__PURE__ */ jsx("div", { children: /* @__PURE__ */ jsx(L, { a: "1" }) });
};
const Ctx = createContext("none");
const Show = ({ p }) => {
	const v = p && use(p);
	return /* @__PURE__ */ jsxs("em", { children: [useContext(Ctx), v] });
};
const contexts = () => {
	const p = delay(5, "p"), q = delay(10, "q");
	return /* @__PURE__ */ jsxs(Ctx, {
		value: "a",
		children: [
			/* @__PURE__ */ jsx(Show, { p }),
			/* @__PURE__ */ jsx(Ctx, {
				value: "b",
				children: /* @__PURE__ */ jsxs(Suspense, {
					fallback: /* @__PURE__ */ jsx(Show, {}),
					children: [
						/* @__PURE__ */ jsx(Show, { p: q }),
						/* @__PURE__ */ jsx(Ctx, {
							value: "c",
							children: /* @__PURE__ */ jsx(Show, { p })
						}),
						/* @__PURE__ */ jsx(Show, { p })
					]
				})
			}),
			/* @__PURE__ */ jsx(Show, {})
		]
	});
};
const Twice = ({ p, q }) => {
	const [n] = useState(() => "init"), a = use(p), m = useMemo(() => a + "!", [a]), b = use(q), id = useId();
	return /* @__PURE__ */ jsxs("p", {
		id,
		children: [
			n,
			a,
			m,
			b
		]
	});
};
const twice = () => {
	const p = delay(5, "p"), q = delay(10, "q");
	return /* @__PURE__ */ jsxs(Suspense, {
		fallback: "t",
		children: [/* @__PURE__ */ jsx(Twice, {
			p,
			q
		}), /* @__PURE__ */ jsx(Id, {})]
	});
};
const Uncached = () => /* @__PURE__ */ jsx("b", { children: use(delay(3, "u")) });
const uncached = () => /* @__PURE__ */ jsx(Suspense, {
	fallback: "t",
	children: /* @__PURE__ */ jsx(Uncached, {})
});
const promiseChild = () => {
	const p = delay(5, /* @__PURE__ */ jsx("b", { children: "x" })), q = delay(5, ["l", /* @__PURE__ */ jsx("i", { children: "m" }, "1")]);
	return /* @__PURE__ */ jsxs("div", { children: [
		"a",
		p,
		"b",
		/* @__PURE__ */ jsxs(Suspense, {
			fallback: "c",
			children: [q, "d"]
		})
	] });
};
const thrown = () => {
	let v;
	const p = delay(5).then(() => {
		v = "done";
	});
	const T = () => {
		if (!v) throw p;
		return v;
	};
	return /* @__PURE__ */ jsxs(Suspense, {
		fallback: "t",
		children: ["a", /* @__PURE__ */ jsx(T, {})]
	});
};
const abortShell = () => {
	const p = delay(500, "x");
	return {
		node: /* @__PURE__ */ jsx("div", { children: /* @__PURE__ */ jsx(Read, { p }) }),
		abort: 5
	};
};
const abortBoundary = () => {
	const p = delay(500, "x"), q = delay(3, "q");
	return {
		node: /* @__PURE__ */ jsxs("div", { children: [
			/* @__PURE__ */ jsx(Suspense, {
				fallback: "f",
				children: /* @__PURE__ */ jsx(Read, { p })
			}),
			/* @__PURE__ */ jsxs(Suspense, {
				fallback: "g",
				children: [/* @__PURE__ */ jsx(Read, { p: q }), /* @__PURE__ */ jsx(Read, { p })]
			}),
			/* @__PURE__ */ jsx(Suspense, {
				fallback: /* @__PURE__ */ jsx(Read, { p }),
				children: "ok"
			})
		] }),
		abort: 10,
		options: { digest }
	};
};
const abortFallback = () => {
	const p = delay(500, "x");
	return {
		node: /* @__PURE__ */ jsx("div", { children: /* @__PURE__ */ jsxs(Suspense, {
			fallback: "outer",
			children: [/* @__PURE__ */ jsx("p", { children: "1" }), /* @__PURE__ */ jsx(Suspense, {
				fallback: /* @__PURE__ */ jsx(Read, { p }),
				children: /* @__PURE__ */ jsx(Read, { p })
			})]
		}) }),
		abort: 10
	};
};
const table = () => {
	const p = delay(5, "c"), W = ({ children }) => {
		use(p);
		return children;
	};
	return /* @__PURE__ */ jsxs(Fragment, { children: [
		/* @__PURE__ */ jsxs("table", { children: [
			/* @__PURE__ */ jsxs("tbody", { children: [/* @__PURE__ */ jsx(Suspense, {
				fallback: /* @__PURE__ */ jsx("tr", { children: /* @__PURE__ */ jsx("td", { children: "f" }) }),
				children: /* @__PURE__ */ jsx(W, { children: /* @__PURE__ */ jsx("tr", { children: /* @__PURE__ */ jsx("td", { children: "r" }) }) })
			}), /* @__PURE__ */ jsx("tr", { children: /* @__PURE__ */ jsx(Suspense, {
				fallback: /* @__PURE__ */ jsx("td", { children: "f" }),
				children: /* @__PURE__ */ jsx(W, { children: /* @__PURE__ */ jsx("td", { children: "t" }) })
			}) })] }),
			/* @__PURE__ */ jsx(Suspense, {
				fallback: /* @__PURE__ */ jsx("tbody", {}),
				children: /* @__PURE__ */ jsx(W, { children: /* @__PURE__ */ jsx("tbody", {}) })
			}),
			/* @__PURE__ */ jsx("colgroup", { children: /* @__PURE__ */ jsx(Suspense, { children: /* @__PURE__ */ jsx(W, { children: /* @__PURE__ */ jsx("col", {}) }) }) })
		] }),
		/* @__PURE__ */ jsx("svg", { children: /* @__PURE__ */ jsx(Suspense, { children: /* @__PURE__ */ jsx(W, { children: /* @__PURE__ */ jsx("path", {}) }) }) }),
		/* @__PURE__ */ jsx("math", { children: /* @__PURE__ */ jsx(Suspense, { children: /* @__PURE__ */ jsx(W, { children: /* @__PURE__ */ jsx("mi", {}) }) }) })
	] });
};
const options = () => {
	const p = delay(5, "c");
	return {
		node: /* @__PURE__ */ jsx("main", { children: /* @__PURE__ */ jsx(Suspense, {
			fallback: "x",
			children: /* @__PURE__ */ jsx(Read, { p })
		}) }),
		options: {
			identifierPrefix: "pre-",
			nonce: "n1",
			bootstrapScripts: ["/a.js", {
				src: "/b.js",
				integrity: "i",
				crossOrigin: "anonymous"
			}],
			bootstrapModules: ["/m.js", {
				src: "/n.js",
				crossOrigin: "use-credentials"
			}],
			bootstrapScriptContent: "go()",
			importMap: { imports: { a: "/<a.js" } }
		}
	};
};
const documentWaits = () => {
	const p = delay(5, "c");
	return /* @__PURE__ */ jsxs("html", { children: [/* @__PURE__ */ jsx("head", { children: /* @__PURE__ */ jsx("title", { children: "t" }) }), /* @__PURE__ */ jsx("body", { children: /* @__PURE__ */ jsx(Suspense, {
		fallback: "x",
		children: /* @__PURE__ */ jsx(Read, { p })
	}) })] });
};
const documentInBoundary = () => {
	const p = delay(5, "c");
	return /* @__PURE__ */ jsx(Suspense, {
		fallback: /* @__PURE__ */ jsx("html", { children: /* @__PURE__ */ jsx("body", { children: "loading" }) }),
		children: /* @__PURE__ */ jsxs("html", {
			lang: "x",
			children: [/* @__PURE__ */ jsx("head", { children: /* @__PURE__ */ jsx("meta", { name: "a" }) }), /* @__PURE__ */ jsx("body", { children: /* @__PURE__ */ jsx(Read, { p }) })]
		})
	});
};
const documentInBoundaryFails = () => /* @__PURE__ */ jsx(Suspense, {
	fallback: /* @__PURE__ */ jsx("html", { children: /* @__PURE__ */ jsx("body", { children: "error" }) }),
	children: /* @__PURE__ */ jsx("html", {
		lang: "x",
		children: /* @__PURE__ */ jsx("body", { children: /* @__PURE__ */ jsx(Throw, { m: "doc" }) })
	})
});
const activity = () => {
	const p = delay(5, "c");
	return /* @__PURE__ */ jsxs(Fragment, { children: [
		/* @__PURE__ */ jsx(Activity, { children: /* @__PURE__ */ jsx(Read, { p }) }),
		/* @__PURE__ */ jsx(Activity, {
			mode: "hidden",
			children: /* @__PURE__ */ jsx(Throw, {})
		}),
		/* @__PURE__ */ jsx(Suspense, {
			fallback: "q",
			children: /* @__PURE__ */ jsxs(Activity, { children: ["t", /* @__PURE__ */ jsx(Read, { p })] })
		})
	] });
};
const classWaits = () => {
	const p = delay(5, "c");
	class K extends Component {
		render() {
			return /* @__PURE__ */ jsxs("p", { children: [/* @__PURE__ */ jsx(Read, { p }), this.props.x] });
		}
	}
	return /* @__PURE__ */ jsx(Suspense, {
		fallback: "q",
		children: /* @__PURE__ */ jsx(K, { x: "1" })
	});
};
const listWaits = () => {
	const ps = [
		9,
		3,
		6,
		1
	].map((n) => delay(n * 4, "v" + n));
	return /* @__PURE__ */ jsx("ul", { children: ps.map((p, i) => /* @__PURE__ */ jsx("li", { children: /* @__PURE__ */ jsxs(Suspense, {
		fallback: i,
		children: [/* @__PURE__ */ jsx(Read, { p }), /* @__PURE__ */ jsx(Id, {})]
	}) }, i)) });
};
const childless = () => {
	const p = delay(5, null), N = () => use(p);
	return /* @__PURE__ */ jsxs("div", { children: [/* @__PURE__ */ jsx(Suspense, {
		fallback: "f",
		children: /* @__PURE__ */ jsx(N, {})
	}), /* @__PURE__ */ jsx(Suspense, {
		fallback: "f",
		children: /* @__PURE__ */ jsx(Fragment, { children: /* @__PURE__ */ jsx(N, {}) })
	})] });
};
export { abortBoundary, abortFallback, abortShell, activity, bigContent, bigNested, browserOnly, browserShell, childless, chunkSize, classWaits, contexts, documentInBoundary, documentInBoundaryFails, documentWaits, fallbackLate, fallbackWaits, lazyComponent, lazyFails, lazyMemo, listWaits, options, partial, promiseChild, ready, several, shellWaits, simple, table, textAround, thrown, throws, throwsFallback, throwsLate, throwsLater, throwsNested, throwsNoDigest, throwsShell, throwsShellLate, throwsValue, twice, uncached };
